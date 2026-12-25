<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The product form answers and files a Reorder of the order history
 * (order_history_reorder.php) brings from the old order's lines into the new
 * cart, read against the forms as they are now, and what the shopper is told
 * of them.
 *
 * Not in the functions.php manifest: the endpoint loads it with require_once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_pieces.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_form_reads.php');

// Seconds one Reorder may spend on copying files; the ones left are named to
// the shopper, so the page answers before the server cuts it off.
define('PG_ORDER_REORDER_FILE_SECONDS', 20);

// Files the Reorders of one visitor may copy in an hour. More than the
// uploads of an hour (pg_pfu_upload_rate_limit()): a line of 100 pieces with
// two files each comes back whole.
define('PG_ORDER_REORDER_FILE_RATE', 200);

/**
 * What a Reorder makes of the answers one piece gave to one form field: the
 * rows to store, the file to copy, or nothing. Pure.
 *
 * @param array $field   form_fields row as it is now: type, multiple, wysiwyg, maxlength
 * @param array $rows    the answer's form_data rows: data, type, file_id, file_name
 *                       (null: the file is not in Files any more)
 * @param array $options the field's option values
 * @return array 'rows' => list of data and type; 'file' => the row whose file
 *               is copied; 'lost' => the row whose file is no longer stored;
 *               'left' => true when an answer stays behind
 */
function pg_order_reorder_field_answer(array $field, array $rows, array $options = array())
{
    $type = (string) ($field['type'] ?? '');
    $left = array('rows' => array(), 'file' => null, 'lost' => null, 'left' => true);
    $out = array('left' => false) + $left;

    if ($type === 'file upload') {
        $row = $rows ? end($rows) : null;

        if (!$row) {
            return $out;
        }

        // A sweep empties the answer of the file it takes.
        if (((int) ($row['file_id'] ?? 0) <= 0) && ((string) $row['data'] !== '')) {
            return $left;
        }

        $held = ((int) ($row['file_id'] ?? 0) > 0) && ((string) ($row['file_name'] ?? '') !== '');
        $out[$held ? 'file' : 'lost'] = $row;

        return $out;
    }

    $values = array();

    foreach ($rows as $row) {
        // The field was a File Upload when it was answered.
        if ((int) ($row['file_id'] ?? 0) > 0) {
            return $left;
        }

        if (trim((string) $row['data']) !== '') {
            $values[] = $row;
        }
    }

    $moment = in_array($type, array('date', 'date and time', 'time'), true);

    // Left empty on purpose: kept so, or the cart would offer the field's
    // default value again.
    if (!$values) {
        $out['rows'] = $rows ? array(array('data' => '', 'type' => $moment ? $type : 'standard')) : array();

        return $out;
    }

    $kept = array();

    foreach ($values as $row) {
        $stored = ((string) ($row['type'] ?? '') === '') ? 'standard' : (string) $row['type'];
        $html = ($type === 'text area') && !empty($field['wysiwyg']) && ($stored === 'html');

        if (($stored !== ($moment ? $type : 'standard')) && !$html) {
            return $left;
        }

        $kept[] = array('data' => (string) $row['data'], 'type' => $stored);
    }

    if (in_array($type, array('pick list', 'radio button', 'check box'), true)) {
        $several = ($type === 'check box') || (($type === 'pick list') && !empty($field['multiple']));
        $data = array_column($kept, 'data');
        $chosen = pg_product_form_chosen($data, $options, $several);
        $kept = array();

        foreach ($options as $option) {
            if (isset($chosen[$option])) {
                $kept[] = array('data' => (string) $option, 'type' => 'standard');
            }
        }

        $out['rows'] = $kept;

        // Counted between the commas and bars, as one row can join several
        // choices and an option can hold a comma itself.
        $words = function (array $values) {
            return count(preg_split('/[,|]/', implode('|', array_unique($values))));
        };
        $out['left'] = !$kept || ($words($data) > $words(array_column($kept, 'data')));

        return $out;
    }

    $limit = in_array($type, array('text box', 'email address', 'text area'), true) ? (int) ($field['maxlength'] ?? 0) : 0;

    // Several rows were the choices of a list. An answer longer than the
    // field takes now cannot be made as it stands.
    if ((count($kept) > 1)
        || (($limit > 0) && (mb_strlen(str_replace("\r\n", "\n", $kept[0]['data'])) > $limit))
        || (($type === 'email address') && !validate_email_address($kept[0]['data']))) {
        return $left;
    }

    $out['rows'] = $kept;

    return $out;
}

/**
 * Whether one of these answers says something or holds a file. Pure.
 *
 * @param array $rows form_data rows: data, file_id
 * @return bool
 */
function pg_order_reorder_answered(array $rows)
{
    foreach ($rows as $row) {
        if ((trim((string) $row['data']) !== '') || ((int) ($row['file_id'] ?? 0) > 0)) {
            return true;
        }
    }

    return false;
}

/**
 * What a Reorder makes of a line's answers to one form, piece by piece: an
 * answer finds its field as the order pages match it
 * (pg_product_form_answers_matched()). Pure.
 *
 * @param array $fields   form_fields rows in order, each with options (values)
 * @param array $answers  form_data rows: quantity_number, form_field_id, name,
 *                        data, type, file_id, file_name
 * @param int   $pieces   how many pieces the form asks for now
 * @param int   $offset   pieces the cart line held before this one was added
 * @param int   $ordered  pieces the old line held; an answer above belongs to none
 * @return array rows (quantity_number, form_field_id, name, data, type),
 *               files and lost (quantity_number, field, answer), left (bool)
 */
function pg_order_reorder_form_plan(array $fields, array $answers, $pieces, $offset, $ordered)
{
    $plan = array('rows' => array(), 'files' => array(), 'lost' => array(), 'left' => false);
    $by_piece = array();

    foreach ($answers as $answer) {
        $by_piece[(int) $answer['quantity_number']][] = $answer;
    }

    ksort($by_piece);

    foreach ($by_piece as $piece => $rows) {
        if (($piece < 1) || ($piece > (int) $ordered)) {
            continue;
        }

        // The form is asked fewer times now, or a set's part comes to more than
        // the 100 pieces a line is asked for.
        if (($piece > (int) $pieces) || ($piece + (int) $offset > 100)) {
            $plan['left'] = $plan['left'] || pg_order_reorder_answered($rows);
            continue;
        }

        $matched = pg_product_form_answers_matched($fields, $rows);

        foreach ($matched['fields'] as $field) {
            $given = $matched['answers'][(int) $field['id']] ?? array();

            if (!$given) {
                continue;
            }

            if (!empty($field['gone']) || in_array($field['type'], array('information', 'signature'), true)) {
                $plan['left'] = $plan['left'] || pg_order_reorder_answered($given);
                continue;
            }

            $answer = pg_order_reorder_field_answer($field, $given, $field['options'] ?? array());
            $number = $piece + (int) $offset;

            foreach ($answer['rows'] as $row) {
                $plan['rows'][] = array(
                    'quantity_number' => $number,
                    'form_field_id' => (int) $field['id'],
                    'name' => (string) $field['name'],
                    'data' => $row['data'],
                    'type' => $row['type'],
                );
            }

            foreach (array('file' => 'files', 'lost' => 'lost') as $kind => $list) {
                if ($answer[$kind] !== null) {
                    $plan[$list][] = array('quantity_number' => $number, 'field' => $field, 'answer' => $answer[$kind]);
                }
            }

            $plan['left'] = $plan['left'] || $answer['left'];
        }
    }

    return $plan;
}

/**
 * The forms a cart line asks now: its product's own, and those of a bundle's
 * parts once answers are stored with their part (form_data.part_product_id).
 *
 * @param int $product_id
 * @return array list of part (0: the line's own form), each (pieces of the
 *               part in one unit of the line), form_quantity_type, fields
 */
function pg_order_reorder_forms_now($product_id)
{
    $asked = array(array('part' => 0, 'product_id' => (int) $product_id, 'each' => 1));

    if (pg_schema_has('form_data', 'part_product_id')) {
        foreach (pg_bundle_items($product_id) as $item) {
            $asked[] = array('part' => (int) $item['product_id'], 'product_id' => (int) $item['product_id'], 'each' => max(1, (int) $item['quantity']));
        }
    }

    $forms = array();

    foreach ($asked as $form) {
        $product = db_item("SELECT form, form_quantity_type FROM products WHERE id = '" . $form['product_id'] . "'");

        if (!$product || ((int) $product['form'] !== 1)) {
            continue;
        }

        $fields = (array) db_items(
            "SELECT id, name, label, type, multiple, wysiwyg, maxlength, upload_folder_id, "
                . (pg_schema_has('form_fields', 'rules') ? 'rules' : 'NULL AS rules') . "
            FROM form_fields
            WHERE (product_id = '" . $form['product_id'] . "') AND (product_id > 0) AND (form_type = 'product')
            ORDER BY sort_order, id");

        foreach ($fields as $key => $field) {
            $fields[$key]['options'] = in_array($field['type'], array('pick list', 'radio button', 'check box'), true)
                ? array_map('strval', (array) db_values("SELECT value FROM form_field_options WHERE form_field_id = '" . (int) $field['id'] . "' ORDER BY sort_order, id"))
                : array();
        }

        $forms[] = $form + array('form_quantity_type' => (string) $product['form_quantity_type'], 'fields' => $fields);
    }

    return $forms;
}

/**
 * Copies the answers and files of the old order's lines onto the lines a
 * Reorder has just added. Called once every line is in the cart: whatever
 * goes wrong here, no line is lost. The answers go first, the files after.
 *
 * @param int   $old_order_id the order that is ordered again, checked to be the shopper's
 * @param int   $new_order_id the new cart
 * @param array $added list of from (the old line), line (the cart line), product_id,
 *                     quantity (the old line's) and before (the units the cart
 *                     line held already: two recipients can become one line)
 * @param int   $user_id files.user of the copies
 * @return array answers, files (how many came along), lost and failed (names
 *               of files), left (bool: an answer stayed behind)
 */
function pg_order_reorder_forms_copy($old_order_id, $new_order_id, array $added, $user_id)
{
    $result = array('answers' => 0, 'files' => 0, 'lost' => array(), 'failed' => array(), 'left' => false);
    $parts = pg_schema_has('form_data', 'part_product_id');
    $files = array();
    $filled = array();

    foreach ($added as $line) {
        $answers = (array) db_items(
            "SELECT form_data.id, form_data.quantity_number, form_data.form_field_id, form_data.data, form_data.type, form_data.file_id,
                " . ($parts ? 'form_data.part_product_id' : "'0'") . " AS part, "
                . pg_form_data_name_sql() . " AS name, " . pg_pfu_order_file_name_sql() . " AS file_name,
                (SELECT files.timestamp FROM files WHERE files.id = form_data.file_id) AS file_time, orders.order_date
            FROM form_data
            INNER JOIN order_items ON order_items.id = form_data.order_item_id
            INNER JOIN orders ON orders.id = order_items.order_id
            WHERE (form_data.order_item_id = '" . (int) $line['from'] . "') AND (form_data.order_item_id > 0)
                AND (order_items.order_id = '" . (int) $old_order_id . "') AND (form_data.form_id = '0')
            ORDER BY form_data.id");

        if (!$answers) {
            continue;
        }

        $by_part = array();

        foreach ($answers as $answer) {
            $by_part[(int) $answer['part']][] = $answer;
        }

        foreach (pg_order_reorder_forms_now($line['product_id']) as $form) {
            $given = $by_part[$form['part']] ?? array();
            unset($by_part[$form['part']]);

            if (!$given) {
                continue;
            }

            $each_piece = ($form['form_quantity_type'] === 'One Form per Quantity');
            $ordered = (int) $line['quantity'] * $form['each'];
            $place = $line['line'] . '-' . $form['part'];

            // One form for the whole line, answered by the line it joined.
            if (!$each_piece && isset($filled[$place])) {
                $result['left'] = $result['left'] || pg_order_reorder_answered($given);
                continue;
            }

            $filled[$place] = true;
            $plan = pg_order_reorder_form_plan(
                $form['fields'],
                $given,
                pg_product_form_pieces($form['form_quantity_type'], $ordered, 0),
                $each_piece ? (int) $line['before'] * $form['each'] : 0,
                $ordered);

            $result['left'] = $result['left'] || $plan['left'];
            $answered = array();

            foreach ($plan['rows'] as $row) {
                $answered[(int) $row['quantity_number']][] = (int) $row['form_field_id'];
            }

            // A value a link put into the field at the add gives way.
            foreach ($answered as $number => $field_ids) {
                db("DELETE FROM form_data
                    WHERE (order_item_id = '" . (int) $line['line'] . "') AND (order_id = '" . (int) $new_order_id . "') AND (form_id = '0') AND (file_id = '0')
                        AND (quantity_number = '" . $number . "') AND (form_field_id IN (" . implode(', ', array_unique($field_ids)) . "))");
            }

            if ($plan['rows']) {
                if (pg_cart_form_answers_store($new_order_id, $line['line'], $plan['rows'])) {
                    $result['answers'] += count(array_filter(array_column($plan['rows'], 'data'), 'strlen'));
                } else {
                    $result['left'] = true;
                }
            }

            foreach ($plan['lost'] as $lost) {
                $result['lost'][] = pg_order_reorder_file_label($lost);
            }

            foreach ($plan['files'] as $file) {
                $files[] = $file + array('line' => (int) $line['line'], 'part' => $form['part']);
            }

            if ($form['part'] > 0) {
                pg_order_reorder_part_mark($line['line'], $form['part'], $plan['rows']);
            }
        }

        // The answers of a form that is switched off, or of a part the set no
        // longer holds.
        foreach ($by_part as $rows) {
            $result['left'] = $result['left'] || pg_order_reorder_answered($rows);
        }
    }

    $until = microtime(true) + PG_ORDER_REORDER_FILE_SECONDS;

    foreach ($files as $file) {
        $state = (microtime(true) < $until) ? pg_order_reorder_file_copy($file, $new_order_id, $user_id) : 'failed';

        if ($state === 'copied') {
            $result['files']++;

            if ($file['part'] > 0) {
                pg_order_reorder_part_mark($file['line'], $file['part'], array(array('form_field_id' => $file['field']['id'])));
            }
        } else {
            $result[$state][] = pg_order_reorder_file_label($file);
        }
    }

    return $result;
}

/**
 * Notes on copied answers the bundle part they belong to; a field belongs to
 * one product, so its id tells the part's answers from the line's own.
 *
 * @param int   $order_item_id
 * @param int   $part
 * @param array $rows form_field_id
 */
function pg_order_reorder_part_mark($order_item_id, $part, array $rows)
{
    $ids = array_unique(array_map('intval', array_column($rows, 'form_field_id')));

    if ($ids) {
        db("UPDATE form_data SET part_product_id = '" . (int) $part . "'
            WHERE (order_item_id = '" . (int) $order_item_id . "') AND (order_item_id > 0) AND (form_id = '0') AND (form_field_id IN (" . implode(', ', $ids) . "))");
    }
}

/**
 * Copies one file onto a line of the new cart, after the checks an upload of
 * it would meet: the field's types and largest size, room on the disk and
 * how many an hour.
 *
 * @param array $file         line, quantity_number, field, answer (file_id, file_name)
 * @param int   $new_order_id
 * @param int   $user_id
 * @return string copied, lost (no longer stored) or failed
 */
function pg_order_reorder_file_copy(array $file, $new_order_id, $user_id)
{
    $file_id = (int) $file['answer']['file_id'];
    $name = (string) $file['answer']['file_name'];
    $path = (pg_order_reorder_file_other($file['answer']) || pg_recycle_file_binned($file_id)) ? '' : pg_file_reader_path($name);

    if (($path === '') || !is_file($path)) {
        return 'lost';
    }

    $size = (int) @filesize($path);
    $limits = pg_upload_limits();
    $refusal = pg_pfu_file_refusal(
        array('name' => $name, 'size' => $size, 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK),
        pg_pfu_rule_clean($file['field']['rules'] ?? null),
        (int) $limits['file_max']);

    if (($refusal !== '') || !pg_explorer_disk_has_room($size) || pg_order_reorder_file_rate_exceeded()) {
        return 'failed';
    }

    $copy = pg_pfu_copy_file($file_id, (int) $file['field']['upload_folder_id'], $user_id);

    return ($copy && pg_pfu_keep($new_order_id, $file['line'], $file['quantity_number'], $file['field'], $copy)) ? 'copied' : 'failed';
}

/**
 * Whether the files row an answer names is another file by now: a database
 * restarted after the newest file was deleted can give its id again, and that
 * file may be someone else's. A file renamed in Files is newer than the order
 * and named otherwise too; it is asked for again rather than guessed at. Pure.
 *
 * @param array $answer data (the name it was sent under), file_name, file_time, order_date
 * @return bool
 */
function pg_order_reorder_file_other(array $answer)
{
    return ((string) $answer['data'] !== (string) $answer['file_name'])
        && ((int) ($answer['file_time'] ?? 0) > (int) ($answer['order_date'] ?? 0));
}

/**
 * Whether the visitor's Reorders have copied the hour's files; each call
 * counts one. Without the firewall's counters nothing is counted.
 *
 * @return bool
 */
function pg_order_reorder_file_rate_exceeded()
{
    if (!function_exists('waf_rate_exceeded') || !function_exists('waf_client_ip') || !function_exists('waf_ip_subject')) {
        return false;
    }

    return waf_rate_exceeded(waf_ip_subject(waf_client_ip()), 'pfu_reorder', PG_ORDER_REORDER_FILE_RATE, 3600);
}

/**
 * How the shopper is told which file: the name it was kept under when it was
 * sent, never that of another file that has its id by now, else the field it
 * answered.
 * Pure.
 *
 * @param array $file field, answer
 * @return string plain text
 */
function pg_order_reorder_file_label(array $file)
{
    foreach (array($file['answer']['data'] ?? '', $file['answer']['file_name'] ?? '', $file['field']['label'] ?? '', $file['field']['name'] ?? '') as $label) {
        $label = rtrim(trim((string) $label), ':');

        if ($label !== '') {
            return $label;
        }
    }

    return lang('File');
}

/**
 * The result once the cart's rules have run: a line they took took its
 * answers and files along, so what the shopper is told is what is there.
 *
 * @param int   $order_id the new cart
 * @param array $result   pg_order_reorder_forms_copy()
 * @return array
 */
function pg_order_reorder_forms_standing($order_id, array $result)
{
    foreach (array('answers' => "(file_id = '0') AND (data != '')", 'files' => "(file_id > 0)") as $key => $where) {
        if ($result[$key] > 0) {
            $result[$key] = (int) db_value("SELECT COUNT(*) FROM form_data WHERE (order_id = '" . (int) $order_id . "') AND (order_item_id > 0) AND (form_id = '0') AND " . $where);
        }
    }

    return $result;
}

/**
 * What the shopper reads about the answers and files: one notice that names
 * the order and asks them to check, one line for the files that are no longer
 * stored and one for those that could not be copied. Plain text. Pure.
 *
 * @param array  $result pg_order_reorder_forms_copy()
 * @param string $number the old order's number
 * @return array
 */
function pg_order_reorder_forms_notices(array $result, $number)
{
    $notices = array();
    $text = array();

    if (($result['answers'] > 0) && ($result['files'] > 0)) {
        $text[] = lang(array('string' => 'The details and files of order {var:1} were copied into your cart. Please check them before you order.', 'vars' => $number));
    } elseif ($result['answers'] > 0) {
        $text[] = lang(array('string' => 'The details of order {var:1} were copied into your cart. Please check them before you order.', 'vars' => $number));
    } elseif ($result['files'] > 0) {
        $text[] = lang(array('string' => 'The files of order {var:1} were copied into your cart. Please check them before you order.', 'vars' => $number));
    }

    if ($result['left']) {
        $text[] = $text
            ? lang('Some details were left out because the product no longer asks for them that way.')
            : lang(array('string' => 'Some details of order {var:1} were left out because the product no longer asks for them that way.', 'vars' => $number));
    }

    if ($text) {
        $notices[] = implode(' ', $text);
    }

    if ($result['lost']) {
        $notices[] = lang(array('string' => 'These files of order {var:1} are no longer stored, please add them again: {var:2}.', 'vars' => array($number, pg_order_reorder_names($result['lost']))));
    }

    if ($result['failed']) {
        $notices[] = lang(array('string' => 'These files of order {var:1} could not be copied, please add them again: {var:2}.', 'vars' => array($number, pg_order_reorder_names($result['failed']))));
    }

    return $notices;
}

/**
 * File names in one line: each once, the first ten. Pure.
 *
 * @param array $names
 * @return string
 */
function pg_order_reorder_names(array $names)
{
    $names = array_values(array_unique($names));

    return implode(', ', array_slice($names, 0, 10)) . ((count($names) > 10) ? ', …' : '');
}
