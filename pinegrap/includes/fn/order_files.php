<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The files a buyer sent with an order's product forms, taken home by the
 * shop: the name each one downloads under (the order's number and the
 * field's name, in the letters they are written in), and one zip of them all
 * with a folder a line. Loaded by its callers; get_file.php is one of them
 * and has no functions.php, so what it calls (pg_order_file_download_name()
 * and what that calls) is plain PHP with db_items(), db_value() and lang().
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
 * A text as a part of a file or folder name: its letters stay in every
 * script; what Windows, a path or the direction of a line would misread
 * goes. At most 150 bytes, so number, field and extension stay under the
 * 255 a file system takes. Pure.
 *
 * @param string $text
 * @return string '' when nothing is left
 */
function pg_order_file_name_part($text)
{
    $clean = preg_replace('/[\x00-\x1f\x7f\x{80}-\x{9f}\x{200e}\x{200f}\x{202a}-\x{202e}\x{2066}-\x{2069}\x{feff}\/\\\\:*?"<>|]+/u', ' ', (string) $text);

    // Not UTF-8: only what is plain ASCII can be trusted.
    if (!is_string($clean)) {
        $clean = preg_replace('/[^\x20-\x7e]+|[\/\\\\:*?"<>|]+/', ' ', (string) $text);
    }

    $clean = mb_strcut(trim(preg_replace('/ {2,}/', ' ', $clean), " ."), 0, 150, 'UTF-8');

    return trim($clean, " .");
}

/**
 * Gives each file of an order the name it downloads under and the folder of
 * its line in the zip: "1042 – Front.pdf" in "1 – Business cards". The files
 * of one field (another line, another piece) are numbered through the whole
 * order, a file deleted since counted, so a name never moves to another
 * file; no two names are alike to a system that ignores capitals. Pure.
 *
 * @param array  $rows         pg_order_file_rows()
 * @param string $order_number orders.order_number
 * @return array the rows with download_name and folder
 */
function pg_order_files_named(array $rows, $order_number)
{
    $bases = array();
    $counts = array();
    $lines = array();

    foreach ($rows as $key => $row) {
        $field = pg_order_file_name_part($row['field_name']);
        $bases[$key] = (string) $order_number . (($field !== '') ? ' – ' . $field : '');
        $folded = mb_strtolower($bases[$key]);
        $counts[$folded] = ($counts[$folded] ?? 0) + 1;
    }

    // A field asked once keeps its name as it is, whatever the numbered
    // files of another field come to.
    $taken = array();

    foreach ($counts as $folded => $count) {
        if ($count === 1) {
            $taken[$folded] = true;
        }
    }

    $numbers = array();

    foreach ($rows as $key => $row) {
        $name = $bases[$key];
        $folded = mb_strtolower($name);

        if ($counts[$folded] > 1) {
            do {
                $numbers[$folded] = ($numbers[$folded] ?? 0) + 1;
                $name = $bases[$key] . ' ' . $numbers[$folded];
            } while (isset($taken[mb_strtolower($name)]));

            $taken[mb_strtolower($name)] = true;
        }

        $stored = (string) $row['file_name'];
        $dot = strrpos($stored, '.');
        $extension = ($dot === false) ? '' : pg_order_file_name_part(substr($stored, $dot + 1));
        $rows[$key]['download_name'] = $name . (($extension !== '') ? '.' . $extension : '');

        $product = pg_order_file_name_part($row['product_name']);
        $rows[$key]['folder'] = (int) $row['line_number'] . (($product !== '') ? ' – ' . $product : '');
    }

    return $rows;
}

/**
 * The files the product form answers of an order hold, by line, piece and
 * answer: the line's own form, then those of the products inside a bundle in
 * its order. An answer whose file was deleted from Files since is among them
 * with stored = false and the name its answer keeps.
 *
 * @param int $order_id
 * @return array file_id, file_name, stored, attachment, folder_id,
 *               field_name (after its product's code inside a bundle),
 *               product_name, line_number
 */
function pg_order_file_rows($order_id)
{
    $order_id = (int) $order_id;

    if ($order_id <= 0) {
        return array();
    }

    // Asked here for get_file.php, which has no pg_order_item_active_sql().
    if (function_exists('pg_order_item_active_sql')) {
        $active = pg_order_item_active_sql();
    } else {
        $active = ((string) db_value("SHOW COLUMNS FROM order_items LIKE 'saved_for_later'") !== '') ? ' AND (order_items.saved_for_later = 0)' : '';
    }

    // Asked here too: get_file.php has no pg_schema_has().
    $parts = ((string) db_value("SHOW COLUMNS FROM form_data LIKE 'part_product_id'") !== '');
    $titled = $parts && ((string) db_value("SHOW COLUMNS FROM order_item_components LIKE 'product_title'") !== '');

    $answers = (array) db_items(
        "SELECT
            form_data.order_item_id,
            " . ($parts ? 'form_data.part_product_id' : '0') . " AS part_product_id,
            part.name AS part_code,
            " . pg_order_part_answer_title_sql('part', $titled) . " AS part_title,
            form_data.file_id,
            form_data.data,
            form_data.name AS answer_name,
            form_fields.name AS field_name,
            files.id AS stored_id,
            files.name AS file_name,
            files.attachment,
            files.folder AS folder_id
        FROM form_data
        INNER JOIN order_items ON order_items.id = form_data.order_item_id
        LEFT JOIN form_fields ON form_fields.id = form_data.form_field_id
        LEFT JOIN files ON files.id = form_data.file_id
        LEFT JOIN products AS part ON part.id = " . ($parts ? 'form_data.part_product_id' : '0') . "
        WHERE
            (order_items.order_id = '" . $order_id . "')
            AND (form_data.form_id = '0')
            AND (form_data.file_id > 0)" . $active . "
        ORDER BY order_items.ship_to_id, order_items.id, " . ($parts ? "IF(form_data.part_product_id = 0, 0, COALESCE((SELECT MIN(order_item_components.id) FROM order_item_components
            WHERE (order_item_components.order_item_id = form_data.order_item_id) AND (order_item_components.product_id = form_data.part_product_id)), 4294967295)),
            form_data.part_product_id, " : '') . "form_data.quantity_number, form_data.id");

    if (!$answers) {
        return array();
    }

    // The order's lines as View Order lists them: by address, then as added.
    $lines = array();

    foreach ((array) db_items(
        "SELECT order_items.id, order_items.product_name, " . pg_order_line_title_sql('order_items', 'products', ((string) db_value("SHOW COLUMNS FROM order_items LIKE 'product_title'") !== '')) . " AS short_description
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE (order_items.order_id = '" . $order_id . "')" . $active . "
        ORDER BY order_items.ship_to_id, order_items.id") as $line) {
        $lines[(int) $line['id']] = array(
            'number' => count($lines) + 1,
            'name' => (trim((string) $line['short_description']) !== '') ? (string) $line['short_description'] : (string) $line['product_name']);
    }

    $rows = array();

    foreach ($answers as $answer) {
        $line = $lines[(int) $answer['order_item_id']];
        $stored = ((int) $answer['stored_id'] > 0);
        $field = ((string) $answer['answer_name'] !== '') ? (string) $answer['answer_name'] : (string) $answer['field_name'];

        if ((int) $answer['part_product_id'] > 0) {
            $field = pg_order_part_name($answer['part_title'], $answer['part_code'], 'code') . ' – ' . $field;
        }

        $rows[] = array(
            'file_id' => (int) $answer['file_id'],
            'file_name' => $stored ? (string) $answer['file_name'] : (string) $answer['data'],
            'stored' => $stored,
            'attachment' => (int) $answer['attachment'],
            'folder_id' => (int) $answer['folder_id'],
            'field_name' => $field,
            'product_name' => $line['name'],
            'line_number' => $line['number'],
        );
    }

    return $rows;
}

/**
 * The name a product form answer's file downloads under, for get_file.php
 * once it has let the visitor in; '' for a file of a cart, which has no
 * number yet and keeps its stored name.
 *
 * @param int   $file_id
 * @param array $lines   pg_pfu_file_lines()
 * @return string
 */
function pg_order_file_download_name($file_id, $lines)
{
    foreach ((array) $lines as $line) {
        $order_id = (int) ($line['order_id'] ?? 0);
        $number = ($order_id > 0) ? (string) db_value("SELECT order_number FROM orders WHERE id = '" . $order_id . "'") : '';

        if (($number === '') || ($number === '0')) {
            continue;
        }

        foreach (pg_order_files_named(pg_order_file_rows($order_id), $number) as $row) {
            if ($row['file_id'] === (int) $file_id) {
                return $row['download_name'];
            }
        }
    }

    return '';
}

/**
 * Whether View Order offers the zip: a placed order with a file still in
 * Files, on a server that can make one. Pure.
 *
 * @param array  $rows         pg_order_file_rows()
 * @param string $order_number
 * @param bool   $zip_ready    class_exists('ZipArchive')
 * @return int how many files, 0 for no button
 */
function pg_order_files_offered(array $rows, $order_number, $zip_ready)
{
    if (!$zip_ready || ((string) $order_number === '') || ((string) $order_number === '0')) {
        return 0;
    }

    return count(array_filter(array_column($rows, 'stored')));
}

/**
 * View Order's "Download files" button, '' when there is nothing to offer.
 *
 * @param int    $order_id
 * @param string $order_number
 * @return string HTML
 */
function pg_order_files_button($order_id, $order_number)
{
    $count = class_exists('ZipArchive') ? pg_order_files_offered(pg_order_file_rows($order_id), $order_number, true) : 0;

    if ($count === 0) {
        return '';
    }

    return '<a class="pg-button pg-button-ghost" href="order_files.php?id=' . (int) $order_id . '" title="' . h(lang('The files the customer sent with this order, in one zip')) . '"><i class="bi bi-file-earmark-zip" aria-hidden="true"></i>'
        . h(lang(array('string' => 'Download files ({var:1})', 'vars' => array($count)))) . '</a>';
}

/**
 * The files among an order's the person asking may open, by the one rule
 * every door that hands a file on asks (pg_files_open()).
 *
 * @param array      $rows   pg_order_file_rows()
 * @param array|null $person as pg_files_open() takes it
 * @return array file id => true
 */
function pg_order_files_opening(array $rows, $person = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/file_open.php');

    $files = array();

    foreach ($rows as $row) {
        if ($row['stored']) {
            $files[] = array('id' => $row['file_id'], 'name' => $row['file_name'], 'folder_id' => $row['folder_id'], 'attachment' => $row['attachment']);
        }
    }

    $opening = array();

    foreach (pg_files_open($files, $person) as $id => $answer) {
        if ($answer['open']) {
            $opening[$id] = true;
        }
    }

    return $opening;
}

/**
 * Writes the zip: each file under its line's folder, stored as it is, so
 * nothing is read into memory and pictures and PDFs, compressed already,
 * cost only their copying. A file that is gone is left out and named in one
 * line of a text file.
 *
 * @param array    $files    pg_order_files_named() rows
 * @param string   $zip_path
 * @param callable $path_of  a row => the path of its bytes, '' for none
 * @return array ok (a zip with at least one file was written), added, left_out (names)
 */
function pg_order_files_zip(array $files, $zip_path, $path_of)
{
    $zip = new ZipArchive();
    $added = 0;
    $left_out = array();

    if ($zip->open($zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        return array('ok' => false, 'added' => 0, 'left_out' => array());
    }

    foreach ($files as $file) {
        $path = (string) call_user_func($path_of, $file);
        $entry = $file['folder'] . '/' . $file['download_name'];

        if (($path === '') || !is_file($path) || !is_readable($path) || !$zip->addFile($path, $entry)) {
            $left_out[] = $file['download_name'] . ' (' . $file['file_name'] . ')';
            continue;
        }

        if (method_exists($zip, 'setCompressionName')) {
            $zip->setCompressionName($entry, ZipArchive::CM_STORE);
        }

        $added++;
    }

    if (($added > 0) && $left_out) {
        $zip->addFromString(pg_order_file_name_part(lang('Files left out')) . '.txt',
            lang(array('string' => 'These files could not be added: {var:1}', 'vars' => array(implode(', ', $left_out)))) . "\r\n");
    }

    // close() is where the zip is written: a full disk says so here.
    $written = @$zip->close();

    return array('ok' => ($added > 0) && $written && is_file($zip_path), 'added' => $added, 'left_out' => $left_out);
}

/**
 * A file's description as Files shows it to this person: that of an upload
 * can hold the name the customer's own file had, so a basic user who may not
 * open the file (pg_file_refused()) reads none.
 *
 * @param array $file id, attachment, description
 * @param array $user id, role
 * @return string
 */
function pg_order_file_description(array $file, array $user)
{
    $description = (string) $file['description'];

    if (($description === '') || ((int) ($file['attachment'] ?? 0) !== 1) || ((int) $user['role'] < 3)) {
        return $description;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/file_open.php');

    return pg_file_refused((int) $file['id'], $user) ? '' : $description;
}
