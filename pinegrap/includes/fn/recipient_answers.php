<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the buyer answered for one recipient of an order on the shipping form
 * (a gift note, how to wrap it, where to leave it), for the papers and feeds
 * that go to the person who packs the parcel. Loaded by its callers.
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

/**
 * The stored shipping form answers of a recipient, one row a value.
 *
 * @param int|string $ship_to_id
 * @return array form_field_id, data, name, type, label and field_type (both
 *               '' for a deleted field; type is how the answer was stored,
 *               "standard" for an e-mail field)
 */
function pg_recipient_answers_rows($ship_to_id)
{
    if ((int) $ship_to_id <= 0) {
        return array();
    }

    $rows = db_items(
        "SELECT
            form_data.form_field_id,
            form_data.data,
            " . pg_form_data_name_sql() . " AS name,
            form_data.type,
            COALESCE(form_fields.label, '') AS label,
            COALESCE(form_fields.type, '') AS field_type
        FROM form_data
        LEFT JOIN form_fields ON form_data.form_field_id = form_fields.id
        WHERE form_data.ship_to_id = '" . (int) $ship_to_id . "'
        ORDER BY form_data.id ASC");

    return is_array($rows) ? $rows : array();
}

/**
 * One answer a field: the values of a field that takes several are joined
 * with a comma, a field left empty is left out. A field deleted since is
 * named as it was stored with the answer.
 *
 * @param array $rows as pg_recipient_answers_rows() returns them
 * @return array rows of label, data, type, file_name ('' for no file)
 */
function pg_recipient_answers_join($rows)
{
    $answers = array();

    foreach ((array) $rows as $row) {
        $data = (string) ($row['data'] ?? '');

        if (trim($data) === '') {
            continue;
        }

        // A deleted field keeps its id on the answer; the name tells apart
        // rows that hold none.
        $key = (int) ($row['form_field_id'] ?? 0) . ':' . (string) ($row['name'] ?? '');

        if (isset($answers[$key])) {
            $answers[$key]['data'] .= ', ' . $data;
            $answers[$key]['file_name'] = '';
            continue;
        }

        $label = trim((string) ($row['label'] ?? ''));

        $answers[$key] = array(
            'label' => ($label !== '') ? $label : (string) ($row['name'] ?? ''),
            'data'  => $data,
            'type'  => (string) ($row['type'] ?? ''),
            'file_name' => (string) ($row['file_name'] ?? ''),
        );
    }

    return array_values($answers);
}

/**
 * The answers as a table for paper, '' when nothing was answered. A text
 * keeps its line ends.
 *
 * @param array $rows as pg_recipient_answers_rows() returns them
 * @return string HTML
 */
function pg_recipient_answers_html($rows)
{
    $output = '';

    foreach (pg_recipient_answers_join($rows) as $answer) {
        // An html answer is stored as markup and is filtered, not escaped.
        // "0" is an answer too; the shared writer returns it as it is.
        $output .=
            '<tr>
                <td>' . h($answer['label']) . '</td>
                <td>' . prepare_form_data_for_output($answer['data'], $answer['type'], $answer['type'] != 'html') . '</td>
            </tr>';
    }

    return ($output !== '') ? '<table class="ship_to_answers">' . $output . '</table>' : '';
}

/**
 * The city of a delivery address for a feed that has no field of its own for
 * the district: "Kadıköy, İstanbul", the order every address of the panel is
 * written in. The city alone when there is no district or it repeats the city.
 *
 * @param mixed $district ship_tos.district
 * @param mixed $city     ship_tos.city
 * @return string
 */
function pg_recipient_city_line($district, $city)
{
    $district = pg_order_view_district($district, $city);
    $city = trim((string) $city);

    if ($district === '') {
        return $city;
    }

    return ($city !== '') ? $district . ', ' . $city : $district;
}

/**
 * The stored product form answers of a recipient's lines, one row a value.
 *
 * @param int|string $ship_to_id
 * @return array order_item_id, product_name, quantity_number, form_field_id,
 *               data, name, type, label and field_type ('' for a deleted
 *               field), file_name (NULL when the answer holds no file),
 *               part_product_id (the bundle's product the answer is about, 0
 *               for the line's own form), part_code and part_title, and those of
 *               pg_form_answer_text_sql()
 */
function pg_recipient_line_rows($ship_to_id)
{
    if ((int) $ship_to_id <= 0) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_rich_answer.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_part_forms.php');

    $rows = db_items(
        "SELECT
            form_data.order_item_id,
            order_items.product_name,
            form_data.quantity_number,
            form_data.form_field_id,
            form_data.data,
            " . pg_form_data_name_sql() . " AS name,
            form_data.type,
            COALESCE(form_fields.label, '') AS label,
            COALESCE(form_fields.type, '') AS field_type,
            " . pg_form_answer_text_sql() . ",
            " . pg_pfu_order_file_name_sql() . " AS file_name,
            " . pg_form_data_part_column_sql() . ",
            COALESCE(part.name, '') AS part_code,
            " . pg_order_part_answer_title_sql('part', pg_form_data_part_ready() && pg_order_part_title_ready()) . " AS part_title
        FROM order_items
        INNER JOIN form_data ON form_data.order_item_id = order_items.id
        LEFT JOIN form_fields ON form_data.form_field_id = form_fields.id
        LEFT JOIN products AS part ON part.id = " . (pg_form_data_part_ready() ? 'form_data.part_product_id' : '0') . "
        WHERE order_items.ship_to_id = '" . (int) $ship_to_id . "'
        ORDER BY order_items.id ASC, " . pg_form_data_part_order_sql() . "form_data.quantity_number ASC, " . pg_pfu_answer_order_sql());

    return is_array($rows) ? $rows : array();
}

/**
 * The product form answers as plain notes, "SKU (2): Label: answer", a rich
 * text answer as text. The number of the piece is written only for a line
 * answered more than once; an answer about a product inside a bundle has that
 * product's code after the line's, "SET / CUP (2): Label: answer", its name
 * once the product is deleted.
 *
 * @param array $rows as pg_recipient_line_rows() returns them
 * @return string[]
 */
function pg_recipient_line_notes($rows)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_rich_answer.php');

    $pieces = array();

    foreach ((array) $rows as $row) {
        // An html answer is markup; a note is plain text.
        $row['data'] = pg_form_answer_text($row + array('data_type' => $row['type'] ?? ''));
        $row['type'] = ((string) ($row['type'] ?? '') === 'html') ? 'standard' : ($row['type'] ?? '');
        $pieces[(int) $row['order_item_id'] . ':' . (int) ($row['part_product_id'] ?? 0)][(int) $row['quantity_number']][] = $row;
    }

    $notes = array();

    foreach ($pieces as $forms) {
        foreach ($forms as $number => $form_rows) {
            $part = ((int) ($form_rows[0]['part_product_id'] ?? 0) > 0)
                ? ' / ' . pg_order_part_name($form_rows[0]['part_title'] ?? '', $form_rows[0]['part_code'] ?? '', 'code')
                : '';
            $line = (string) $form_rows[0]['product_name'] . $part . ((count($forms) > 1) ? ' (' . $number . ')' : '');

            foreach (pg_recipient_answers_join($form_rows) as $answer) {
                $text = (string) prepare_form_data_for_output($answer['data'], $answer['type'], false);

                if ($text === '') {
                    continue;
                }

                $notes[] = $line . ': ' . rtrim($answer['label'], ': ') . ': ' . $text;
            }
        }
    }

    return $notes;
}

/**
 * The product form answers by order line and piece, for a screen that shows
 * them beside the line.
 *
 * @param array $rows as pg_recipient_line_rows() returns them
 * @return array order_item_id => 'count' (the highest piece answered) and
 *               'forms' (piece => pg_recipient_answers_join() rows, a piece
 *               left empty is not there); 'parts' with a bundle's product
 *               answered (product id => 'count' and 'forms' of the same
 *               shape); a line with no answer is not there
 */
function pg_recipient_line_forms($rows)
{
    $pieces = array();

    foreach ((array) $rows as $row) {
        $pieces[(int) $row['order_item_id']][(int) ($row['part_product_id'] ?? 0)][max(1, (int) $row['quantity_number'])][] = $row;
    }

    $lines = array();

    foreach ($pieces as $item_id => $parts) {
        foreach ($parts as $part => $forms) {
            $line = array('count' => max(array_keys($forms)), 'forms' => array());

            foreach ($forms as $number => $form_rows) {
                $answers = pg_recipient_answers_join($form_rows);

                if ($answers) {
                    $line['forms'][$number] = $answers;
                }
            }

            if (!$line['forms']) {
                continue;
            }

            if ($part === 0) {
                $lines[$item_id] = $line;
            } else {
                $lines[$item_id] = $lines[$item_id] ?? array('count' => 0, 'forms' => array());
                $lines[$item_id]['parts'][$part] = $line;
            }
        }
    }

    return $lines;
}
