<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2016–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Include-only: opened by its address, nothing has defined the constant.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Letting the product importer take a spreadsheet.
//
// import_products.php reads one format and reads it well: a comma separated
// file, a header row, then a row per product, with a column list that has
// grown for twenty years and a hundred edge cases resolved inside it. None of
// that is worth rewriting to accept a second format.
//
// So nothing here touches the import. A spreadsheet is turned into exactly the
// file the importer already expects, written to the system temp directory, and
// handed over in place of the upload. The importer never learns the difference,
// and a bad spreadsheet fails at this door rather than halfway through a run.

// Is this upload a spreadsheet rather than a text file?
//
// Judged by the name the operator's own machine gave it. Sniffing the bytes
// would be stricter, but a .csv that begins with a zip signature is not a case
// worth designing for, and a correctly named .xlsx that fails to open is
// reported below anyway.
function pg_products_import_is_spreadsheet($file_name)
{
    $extension = strtolower((string) pathinfo((string) $file_name, PATHINFO_EXTENSION));

    return in_array($extension, array('xlsx', 'xlsm', 'xls', 'ods'));
}

/**
 * Why a row's minimum, maximum and default quantity cannot be stored, by the
 * product screen's own rule (needs product_builder.php), or ''. An empty cell
 * is never written, so an updated product's stored value stands for it. A row
 * that changes none of the three is not asked: what the file only gives back
 * keeps no other change of its product out. Pure.
 *
 * @param array $row
 * @param array $positions pg_products_import_quantity_columns() name => position in $row
 * @param array $stored    the product's own values, none for a new product
 * @return string
 */
function pg_products_import_quantities_problem($row, $positions, $stored = array())
{
    $values = array();
    $changed = false;

    foreach (pg_products_import_quantity_columns() as $name) {
        $was = (string) ($stored[$name] ?? '');
        $cell = isset($positions[$name]) ? trim((string) ($row[$positions[$name]] ?? '')) : '';

        if ($cell !== '') {
            $changed = $changed || ($cell !== $was);
            $values[$name] = $cell;
        } elseif ((int) $was > 0) {
            $values[$name] = $was;
        }
    }

    return $changed ? pg_pb_number_fields_problem($values, '', true) : '';
}

/**
 * The columns pg_products_import_quantities_problem() reads together.
 *
 * @return string[]
 */
function pg_products_import_quantity_columns()
{
    return array('minimum_quantity', 'maximum_quantity', 'default_quantity');
}

// A row read from the file with the formula guard of the products export
// taken off every cell (pg_csv_formula_unguard()), so an unchanged export
// imports back as stored: '+90 532 becomes +90 532, '-5 becomes -5.
function pg_products_import_unguard_row($row)
{
    return array_map('pg_csv_formula_unguard', (array) $row);
}

// One row of the import file, or false at its end. No line length limit: a
// limit cut a cell past it (a long full description of a CSV export) and read
// the rest of the line as a row of its own, so the description was stored
// short and a product was made of its tail. The products export writes a
// backslash as any other character and a converted spreadsheet writes it for
// fgetcsv()'s escape; either is read right (pg_csv_row_read()).
function pg_products_import_read_row($handle, $separator)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/csv_row_read.php');

    return pg_csv_row_read($handle, $separator);
}

// Whether an uploaded CSV file writes its prices with a decimal comma
// (pg_products_import_comma_prices()). Reads the rows below the header once and
// leaves the handle where it was.
function pg_products_import_file_comma($handle, $separator, $money_positions)
{
    $start = ftell($handle);

    if (($start === false) || !$money_positions) {
        return false;
    }

    $cells = (function () use ($handle, $separator, $money_positions) {
        while ($row = pg_products_import_read_row($handle, $separator)) {
            foreach ($money_positions as $position) {
                yield (string) ($row[$position] ?? '');
            }
        }
    })();
    $comma = pg_products_import_comma_prices($cells);
    fseek($handle, $start);

    return $comma;
}

// Write one row of a converted spreadsheet for pg_products_import_read_row():
// a cell ending in a backslash keeps its closing quote
// (pg_sheet_import_csv_line(), includes/fn/sheet_import.php). fputcsv() left
// it to be read as escaped, and the next cell was swallowed into the cell, so
// the row's columns moved one place.
function pg_products_import_write_row($handle, $row)
{
    return fwrite($handle, pg_sheet_import_csv_line($row, ','));
}

// Whether a row's contact_group_id cell names a group the importing user may
// not file a product under, as Edit Product refuses it
// (pg_pb_validate_product_post()): a user of the User role (3) reaches only
// the groups $may (validate_contact_group_access()) allows. An empty cell
// leaves the group as stored, 0 takes it off, and the group the product
// already has stays. $current is the product's stored group, '' for a new one.
function pg_products_import_contact_group_refused($role, $cell, $current, $may)
{
    $cell = trim((string) $cell);

    if (((int) $role < 3) || ($cell === '') || ($cell === '0') || ($cell === trim((string) $current))) {
        return false;
    }

    return !call_user_func($may, $cell);
}

// A row's name cell (the product ID / SKU every row is matched by), trimmed
// as Edit Product trims the code it stores: " KALEM-01" read as it stood
// matched no product and created a second one. '' for a short row.
function pg_products_import_row_name($row, $name_key)
{
    return isset($row[$name_key]) ? trim((string) $row[$name_key]) : '';
}

// Whether a row holds any text: a row without a product code but with cells
// is named in the result, a row of empty cells is passed over.
function pg_products_import_row_has_text($row)
{
    foreach ((array) $row as $cell) {
        if (trim((string) $cell) !== '') {
            return true;
        }
    }

    return false;
}

// The products columns that hold a yes or a no.
function pg_products_import_flag_columns()
{
    return array(
        'enabled', 'taxable', 'on_behalf', 'maximum_quantity_scope', 'inventory', 'backorder', 'form', 'shippable',
        'container_required', 'free_shipping', 'commissionable', 'recurring',
        'recurring_schedule_editable_by_customer',
        'recurring_profile_disabled_perform_actions',
        'recurring_profile_disabled_expire_membership',
        'recurring_profile_disabled_revoke_private_access',
        'recurring_profile_disabled_email', 'grant_private_access', 'access_when_paid',
        'gift_card', 'submit_form', 'submit_form_create', 'submit_form_update',
        'add_comment', 'add_comment_only_for_submit_form_update',
        'proof_required');
}

// A yes/no cell as '1' or '0', '' when empty, null when it is neither. A
// word went to the TINYINT column as it stood and was stored as 0: TRUE, and
// the DOĞRU a Turkish Excel makes of it, took the product off sale.
function pg_products_import_flag_cell($cell)
{
    $cell = trim((string) $cell);

    if ($cell === '') {
        return '';
    }

    if (is_numeric($cell)) {
        return (round((float) $cell) > 0) ? '1' : '0';
    }

    $flag = pg_import_yes_no($cell);

    if ($flag === null) {
        $flag = pg_key_code_import_flag($cell);
    }

    if (!is_int($flag)) {
        // The yes and no of the panel's languages, and what Excel writes for
        // TRUE and FALSE in them.
        $words = pg_yes_no_words() + array(
            'wahr' => true, 'falsch' => false,
            'vrai' => true, 'faux' => false,
            'verdadero' => true, 'falso' => false);
        $word = mb_strtolower($cell, 'UTF-8');

        if (!isset($words[$word])) {
            return null;
        }

        $flag = $words[$word] ? 1 : 0;
    }

    return (string) $flag;
}

// A row with its yes/no cells read ($positions: column => position), or
// false when one of them is neither.
function pg_products_import_flag_row($row, $positions)
{
    foreach ($positions as $position) {
        if (!isset($row[$position])) {
            continue;
        }

        $flag = pg_products_import_flag_cell($row[$position]);

        if ($flag === null) {
            return false;
        }

        $row[$position] = $flag;
    }

    return $row;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawals.php');

// A row with its withdrawal_exempt cell read ($position in the row, false
// when the file has no such column), or false when the cell is no reason
// there is. "0" and "none" take the reason off; an empty cell is left empty,
// which leaves the product as it is, the rule of every column. 'none' stands
// in the row for that, as an empty cell is not written. $selection_type is
// the kind the product has after the row: "purchase" is for "donation" alone.
function pg_products_import_withdrawal_row($row, $position, $selection_type = '')
{
    if (($position === false) || !isset($row[$position])) {
        return $row;
    }

    $cell = strtolower(trim((string) $row[$position]));
    $row[$position] = in_array($cell, array('0', 'none'), true) ? 'none' : pg_withdrawal_exempt_code($cell, $selection_type);

    return ($row[$position] === null) ? false : $row;
}

// The kind a row's product has after the import, asked only where the cell
// says "purchase": the row's own selection_type cell, else the stored one,
// '' for a new product, whose kind is then no donation.
function pg_products_import_withdrawal_kind($row, $position, $kind_position, $name)
{
    if (($position === false) || (strtolower(trim((string) ($row[$position] ?? ''))) !== 'purchase')) {
        return '';
    }

    $kind = ($kind_position === false) ? '' : strtolower(trim((string) ($row[$kind_position] ?? '')));

    return ($kind !== '') ? $kind : (string) db_value("SELECT selection_type FROM products WHERE name = '" . e($name) . "'");
}

// The two columns of a product's content, written together.
function pg_products_import_content_columns()
{
    return array('content_amount', 'content_unit');
}

// What a row says its product contains: 'columns' as they are written, null
// when the row says nothing (an empty cell leaves the product as it is), or
// false when the cells are no content. An amount of 0 takes the content off.
// The amount cell may hold its unit too ("750 ml"); a cell left out or empty
// is completed by what the product has ($stored; empty for a new one). Pure.
function pg_products_import_content($row, $column_names, $stored)
{
    $cells = array();

    foreach (pg_products_import_content_columns() as $column) {
        $position = array_search($column, $column_names, true);
        $cells[] = ($position === false) ? '' : trim((string) ($row[$position] ?? ''));
    }

    list($amount, $unit) = $cells;

    if (($amount === '') && ($unit === '')) {
        return null;
    }

    if (preg_match('/^0+([.,]0+)?$/D', $amount) === 1) {
        return pg_product_content_columns(null);
    }

    if ($amount === '') {
        $amount = trim((string) ($stored['content_amount'] ?? ''));
    }

    $content = pg_product_content_read($amount, $unit);

    if (!$content && ($unit === '')) {
        $content = pg_product_content_read($amount, $stored['content_unit'] ?? '');
    }

    return $content ? pg_product_content_columns($content) : false;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_pictures.php');

// What a row's image_name cell writes: 'cell' ('' leaves the stored picture)
// and 'problem' ('' or why it is named in the result). A product's picture is
// the name of a file of the site, so
// - this site's own address of a file is read as that file's name;
// - an address on another site is never written ('address'): every page would
//   ask this site for it and show a broken picture; the file it is fetched
//   into is (pg_products_import_picture_row());
// - a name no file has ('missing') leaves a picture that works, and is stored
//   on a product without one, whose file may be uploaded after the import.
// $stored is the product's picture, $base the site's address, $exists
// answers whether a file of a name is on the site.
function pg_products_import_picture_cell($cell, $stored, $base, $exists)
{
    $cell = trim((string) $cell);

    $cell = pg_product_picture_own_name($cell, $base);

    if ($cell === '') {
        return array('cell' => '', 'problem' => '');
    }

    if (preg_match('~^([a-z][a-z0-9+.-]*:)?//~i', $cell)) {
        return array('cell' => '', 'problem' => 'address');
    }

    if (call_user_func($exists, $cell)) {
        return array('cell' => $cell, 'problem' => '');
    }

    // The name the camera or the photographer gave it: Files keeps the picture
    // under the name the upload made of it (no spaces, no Turkish letters).
    $uploaded = prepare_file_name($cell);

    if (($uploaded !== $cell) && call_user_func($exists, $uploaded)) {
        return array('cell' => $uploaded, 'problem' => '');
    }

    // The name an upload made of it while the letters of other alphabets were
    // left out ("Чашка AB-12.jpg" was "AB-12.jpg"). Nothing but the extension
    // left is no name of this picture.
    $before = prepare_file_name($cell, false);

    if (($before !== $uploaded) && (pg_file_name_stem($before) !== 'file') && call_user_func($exists, $before)) {
        return array('cell' => $before, 'problem' => '');
    }

    $stored = trim((string) $stored);
    $keeps = ($stored !== '') && call_user_func($exists, $stored);

    return array('cell' => $keeps ? '' : $cell, 'problem' => 'missing');
}

// pg_products_import_picture_cell(), with an address on another site made a
// file: 'url' is the address to fetch after the row is written ('' for none).
// The address the product is stored with stays as it is, and one that was
// fetched before is the file it became. $ready is
// pg_product_picture_fetch_ready(), $fetched answers address => file name
// (pg_product_pictures_fetched()).
function pg_products_import_picture_row($cell, $stored, $base, $exists, $ready, $fetched)
{
    $read = pg_products_import_picture_cell($cell, $stored, $base, $exists) + array('url' => '');

    if ($read['problem'] !== 'address') {
        return $read;
    }

    $url = pg_product_picture_fetch_address($cell);

    if (($url !== '') && ($url === pg_product_picture_fetch_address($stored))) {
        return array('cell' => '', 'problem' => '', 'url' => '');
    }

    if (($url === '') || !$ready) {
        return $read;
    }

    $names = call_user_func($fetched, array($url));

    return isset($names[$url])
        ? array('cell' => $names[$url], 'problem' => '', 'url' => '')
        : array('cell' => '', 'problem' => '', 'url' => $url);
}

// After a row was written: its address goes on the waiting list, in the place
// of the main picture with the gallery behind it; a file named instead takes
// the product off the list. $picture is pg_products_import_picture_row().
// Whether an address waits now.
function pg_products_import_picture_after($product_id, $picture, $user_id)
{
    if (($picture['url'] === '') && ($picture['cell'] === '')) {
        return false;
    }

    $slots = ($picture['url'] === '') ? array() : array_merge(
        array(array('url' => $picture['url'])),
        pg_product_picture_list(pg_product_more_images(array($product_id))[(int) $product_id] ?? array()));

    return pg_product_picture_fetch_queue($product_id, $slots, $user_id) && ($picture['url'] !== '');
}

// Puts a file's picture first among a product's pictures, before the row is
// written: it takes the main one's place, and one of the gallery moves to the
// front, as on the product screen, instead of showing twice in the gallery and
// in the feeds. Whether anything changed; an empty cell changes nothing.
function pg_products_import_picture_first($product_id, $file_name)
{
    $file_name = trim((string) $file_name);

    if ($file_name === '') {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_pictures_write.php');

    $stored = pg_product_images_stored($product_id);
    $key = mb_strtolower($file_name, 'UTF-8');
    $images = array_merge(array($file_name), array_values(array_filter(array_slice($stored, 1), function ($name) use ($key) {
        return mb_strtolower(trim((string) $name), 'UTF-8') !== $key;
    })));

    if ($images === $stored) {
        return false;
    }

    pg_product_images_write($product_id, $images);

    return true;
}

// A row with its cells of blanks alone (spaces, tabs, a no-break space) made
// empty, which leaves their columns as stored: a supplier's file pads empty
// cells, and the blank was written over the product's name and keywords.
function pg_products_import_blank_cells($row)
{
    return array_map(function ($cell) {
        return (trim(str_replace("\xC2\xA0", ' ', (string) $cell)) === '') ? '' : $cell;
    }, (array) $row);
}

// A barcode as it is compared: digits lose their first zeros, since the same
// GTIN is written with 12, 13 or 14 of them. '' for none.
function pg_products_import_gtin_key($gtin)
{
    $gtin = trim((string) $gtin);

    return ctype_digit($gtin) ? ltrim($gtin, '0') : mb_strtolower($gtin, 'UTF-8');
}

// The products on file by their barcode: key => product code, the first
// product of a barcode. $products are rows with name and gtin.
function pg_products_import_gtin_holders($products)
{
    $holders = array();

    foreach ((array) $products as $product) {
        $key = pg_products_import_gtin_key($product['gtin']);

        if (($key !== '') && !isset($holders[$key])) {
            $holders[$key] = (string) $product['name'];
        }
    }

    return $holders;
}

// The code of the product that already has a barcode, '' when none has.
function pg_products_import_gtin_holder($gtin, $holders)
{
    $key = pg_products_import_gtin_key($gtin);

    return (($key !== '') && isset($holders[$key])) ? (string) $holders[$key] : '';
}

// What an import row may write beside the products row itself, as one text to
// compare: the stock count and mark, the stock and shelf of each location, the
// fixed market prices and the submit form fields.
function pg_products_import_side_state($product_id)
{
    $id = "'" . (int) $product_id . "'";
    $state = array(db_items("SELECT inventory_quantity, out_of_stock FROM products WHERE id = " . $id));

    if (pg_stock_has_locations()) {
        $state[] = db_items("SELECT location_id, quantity FROM product_stock WHERE product_id = " . $id . " ORDER BY location_id");
    }

    if (pg_bins_ready()) {
        $state[] = db_items("SELECT location_id, bin FROM product_bins WHERE product_id = " . $id . " ORDER BY location_id");
    }

    if (pg_market_prices_ready()) {
        $state[] = db_items("SELECT market_id, price FROM market_prices WHERE product_id = " . $id . " ORDER BY market_id");
    }

    $state[] = db_items("SELECT action, form_field_id, value FROM product_submit_form_fields WHERE product_id = " . $id . " ORDER BY action, form_field_id, value");

    return serialize($state);
}

// A row whose cells that differ from the stored text in line ends alone hold
// the stored text (pg_import_line_ends_kept()), so they change nothing.
// $positions are the file's columns by name; $read is given the names of those
// whose cell has a line break and returns what is stored in them by name.
function pg_products_import_line_ends_row($row, $positions, $read)
{
    $positions = array_filter($positions, function ($position) use ($row) {
        return strpbrk((string) ($row[$position] ?? ''), "\r\n") !== false;
    });

    if (!$positions) {
        return $row;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/import_cell.php');

    foreach ((array) $read(array_keys($positions)) as $column => $stored) {
        $row[$positions[$column]] = pg_import_line_ends_kept($row[$positions[$column]], $stored);
    }

    return $row;
}

// Writes the submit form values of a row (the sfc_ and sfu_ columns, $fields
// as pg_products_import_headings() lists them). Only a field whose cell holds a
// value is written; a field without a column and an empty cell, one emptied
// because the workbook cut it included, keep the stored value. The values of
// another custom form go: order completion reads a product's values without
// asking which form the field is on.
function pg_products_import_submit_form_write($product_id, $fields, $row)
{
    if (!$fields) {
        return;
    }

    $product_id = (int) $product_id;
    $page_id = (int) db_value("SELECT submit_form_custom_form_page_id FROM products WHERE id = '" . $product_id . "'");

    // Without a custom form there is no field to write to.
    if (!$page_id) {
        return;
    }

    db(
        "DELETE FROM product_submit_form_fields
        WHERE
            (product_id = '" . $product_id . "')
            AND (form_field_id NOT IN (SELECT id FROM form_fields WHERE page_id = '" . $page_id . "'))");

    foreach ($fields as $field) {
        $value = trim(pg_products_import_row_value($row, $field['column']));

        if ($value === '') {
            continue;
        }

        // A field of another form is not written.
        $field_id = (int) db_value(
            "SELECT id
            FROM form_fields
            WHERE
                (name = '" . e($field['name']) . "')
                AND (page_id = '" . $page_id . "')");

        if (!$field_id) {
            continue;
        }

        if (strpbrk($value, "\r\n") !== false) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/import_cell.php');

            $value = pg_import_line_ends_kept($value, db_value(
                "SELECT value
                FROM product_submit_form_fields
                WHERE
                    (product_id = '" . $product_id . "')
                    AND (action = '" . e($field['action']) . "')
                    AND (form_field_id = '" . $field_id . "')"));
        }

        db(
            "DELETE FROM product_submit_form_fields
            WHERE
                (product_id = '" . $product_id . "')
                AND (action = '" . e($field['action']) . "')
                AND (form_field_id = '" . $field_id . "')");

        db(
            "INSERT INTO product_submit_form_fields (
                product_id,
                action,
                form_field_id,
                value)
            VALUES (
                '" . $product_id . "',
                '" . e($field['action']) . "',
                '" . $field_id . "',
                '" . e($value) . "')");
    }
}

// The columns of a row whose cell is only what a spreadsheet left of the
// product's stored number (pg_sheet_damaged_number()): a GTIN of 0012345678905
// comes back as 12345678905 or 1,23457E+10, and an MPN of 10-12 as the date
// 10.Ara (pg_sheet_damaged_date()). $positions are the number columns
// of the file by name, $stored the product's row.
function pg_products_import_damaged_numbers($row, $positions, $stored)
{
    $damaged = array();

    foreach ($positions as $column => $position) {
        if (isset($row[$position], $stored[$column])
            && (pg_sheet_damaged_number($row[$position], $stored[$column]) || pg_sheet_damaged_date($row[$position], $stored[$column]))) {
            $damaged[] = $column;
        }
    }

    return $damaged;
}

// The number columns of a row whose cell is a number a spreadsheet shortened
// (8,69012E+12): its digits are lost, so it is no value for a product. A cell
// that is on file just so ($stored, the product's row) is one the shop wrote.
function pg_products_import_shortened_numbers($row, $positions, $stored = array())
{
    $shortened = array();

    foreach ($positions as $column => $position) {
        $cell = trim((string) ($row[$position] ?? ''));

        if (pg_sheet_shortened_number($cell) && ($cell !== trim((string) ($stored[$column] ?? '')))) {
            $shortened[] = $column;
        }
    }

    return $shortened;
}

// What to do about a file a spreadsheet broke.
function pg_products_import_excel_advice()
{
    return lang('Export the products again as an Excel workbook (.xlsx) and make your change in that file.') . pg_products_import_excel_hint();
}

// Where the products are exported as a workbook, which the Products list does
// not do: the end of each sentence that asks for one.
function pg_products_import_excel_hint()
{
    return ' ' . lang('The Excel file is in Catalog Manager: open the Import / Export menu and choose Export Products (Excel).');
}

// Whether one of a row's price cells is a date: a spreadsheet took the price
// for one (pg_sheet_date_cell()). $positions are the places of the price
// columns, those of the markets too.
function pg_products_import_price_is_date($row, $positions)
{
    foreach ($positions as $position) {
        if (pg_sheet_date_cell($row[$position] ?? '')) {
            return true;
        }
    }

    return false;
}

// The first row, by its number among the rows read (the headings are 1), that
// is the rest of a product's text and no product, 0 for none. A spreadsheet
// that opened the export with another separator ends the row at a line break
// inside a description; once its first column is split at the commas, the
// product's row stops there and the rest of the text stands where the names
// do, closed by the quote that ended the cell. Imported, it cut the stored
// description short and made a product of the rest.
//
// Told only in a file with the columns the export fills on every row: a row
// that has none of them stops short. $names is the file's columns by position.
// The handle is left where it was.
function pg_products_import_broken_row($handle, $separator, $names)
{
    $filled = array_keys(array_intersect($names, array('minimum_quantity', 'recurring', 'gift_card', 'shippable')));

    if (count($filled) < 4) {
        return 0;
    }

    $start = ftell($handle);
    $number = 1;
    $short = false;
    $broken = 0;

    while ($row = pg_products_import_read_row($handle, $separator)) {
        $number++;
        $first = trim((string) $row[0]);

        if ($short && (substr($first, -1) === '"') && (substr_count($first, '"') % 2 === 1)) {
            $broken = $number;
            break;
        }

        $short = (trim(implode('', array_intersect_key($row, array_flip($filled)))) === '');
    }

    fseek($handle, $start);

    return $broken;
}

// The site's labels of the four custom product fields, by number.
function pg_products_import_custom_labels()
{
    return array(
        1 => (string) ECOMMERCE_CUSTOM_PRODUCT_FIELD_1_LABEL,
        2 => (string) ECOMMERCE_CUSTOM_PRODUCT_FIELD_2_LABEL,
        3 => (string) ECOMMERCE_CUSTOM_PRODUCT_FIELD_3_LABEL,
        4 => (string) ECOMMERCE_CUSTOM_PRODUCT_FIELD_4_LABEL);
}

// The weight and size columns of a file and the unit each heading names.
//
// $headings is the file's first row, $column_names what
// pg_products_import_headings() read from it, $labels the custom fields'
// labels by number. Answers 'units' (column => unit, '' for a heading without
// one: pounds or inches), 'headings' (column => heading as written),
// 'column_names', and 'problem', the text that refuses the file: a heading
// whose unit is not known, or two columns of the same measure.
//
// A custom field labelled "Length (cm)" stands beside the bare "length" in a
// file exported before the headings named a unit; it is the custom field
// there, as it was.
function pg_products_import_measures($headings, $column_names, $labels)
{
    $positions = array();
    $read = array('units' => array(), 'headings' => array(), 'column_names' => $column_names, 'problem' => '');
    $headings = array_values((array) $headings);
    $labels = array_map(function ($label) {
        return mb_strtolower((string) $label);
    }, (array) $labels);

    foreach ($headings as $position => $heading) {
        $measure = pg_measure_heading((string) $heading);

        if ($measure === null) {
            continue;
        }

        if ($measure['unit'] !== null) {
            $positions[$measure['field']][$position] = $measure['unit'];

        // A custom field's label may read as one; the import knows it then.
        } elseif (($column_names[$position] ?? false) === false) {
            $read['problem'] = lang(array('string' => 'The unit in the heading "{var:1}" is not known, so the file was not imported. Name a weight in kg, g, lb or oz and a length, width or height in cm, mm or in, as in Weight (kg) or Length (cm).', 'vars' => array(trim((string) $heading))));

            return $read;
        }
    }

    foreach ($positions as $field => $units) {
        if ((count($units) > 1) && in_array('', $units, true)) {
            foreach ($units as $position => $unit) {
                $slot = ($unit !== '') ? array_search(mb_strtolower((string) $headings[$position]), $labels, true) : false;

                if ($slot !== false) {
                    $read['column_names'][$position] = 'custom_field_' . $slot;
                    unset($units[$position]);
                }
            }
        }

        if (count($units) > 1) {
            $twice = array_map('trim', array_intersect_key($headings, $units));
            $read['problem'] = lang(array('string' => 'The file has more than one column for the same measure, so it was not imported: {var:1}. Keep one of them.', 'vars' => array(implode(', ', $twice))));

            return $read;
        }

        $read['units'][$field] = (string) reset($units);
        $read['headings'][$field] = trim((string) $headings[key($units)]);
    }

    return $read;
}

// The units a chosen file is read in, as the import screen shows them before
// the import: one line a sheet, and on a site in kilograms and centimetres
// how to name the unit where a heading names none. HTML, '' for a file
// without a weight or size column. $sheets is sheet name => heading row (''
// for a file of one), $convert a heading's products column.
function pg_products_import_units_html($sheets, $convert, $labels, $metric)
{
    $names = array('weight' => lang('Weight'), 'length' => lang('Length'), 'width' => lang('Width'), 'height' => lang('Height'));
    $output = '';

    foreach ($sheets as $sheet => $headings) {
        $columns = pg_products_import_headings($headings, $convert);
        $read = pg_products_import_measures($headings, $columns['column_names'], $labels);
        $title = ((string) $sheet !== '') ? '<div class="fw-bold">' . h($sheet) . '</div>' : '';

        if ($read['problem'] !== '') {
            $output .= '<div class="alert theme-danger py-3 px-5 small my-3">' . $title . h($read['problem']) . '</div>';
            continue;
        }

        if (!$read['units']) {
            continue;
        }

        $units = array();
        $bare = array();

        foreach (array_intersect_key($names, $read['units']) as $field => $name) {
            $unit = $read['units'][$field];
            $units[] = $name . ': ' . (($unit !== '') ? $unit : pg_measure_unit_code($field, false));

            // One line for the weight, one for the sizes.
            if ($metric && ($unit === '')) {
                $bare += array(($field === 'weight') ? 'weight' : 'size' => ucfirst($field) . ' (' . pg_measure_unit_code($field, true) . ')');
            }
        }

        $output .= '<div class="alert theme-primary py-3 px-5 small my-3">' . $title .
            '<div><i class="bi bi-info-circle me-1" aria-hidden="true"></i>' . h(lang(array('string' => 'Units read from the headings: {var:1}', 'vars' => array(implode(', ', $units))))) . '</div>';

        if (isset($bare['weight'])) {
            $output .= '<div>' . h(lang(array('string' => 'Read as pounds. Name the unit in the heading, as in {var:1}, to change it.', 'vars' => array($bare['weight'])))) . '</div>';
        }

        if (isset($bare['size'])) {
            $output .= '<div>' . h(lang(array('string' => 'Read as inches. Name the unit in the heading, as in {var:1}, to change it.', 'vars' => array($bare['size'])))) . '</div>';
        }

        $output .= '</div>';
    }

    return $output;
}

// Answers the screen's question about the chosen file in JSON and ends the
// request. The token is checked here, as a refusal must be JSON as well.
function pg_products_import_units_answer($convert)
{
    $session_token = (string) ($_SESSION['software']['token'] ?? '');
    $token = (isset($_POST['token']) && is_string($_POST['token'])) ? $_POST['token'] : '';
    header('Content-Type: application/json; charset=utf-8');

    if (($session_token === '') || !hash_equals($session_token, $token)) {
        http_response_code(403);
        echo json_encode(array('status' => 'error', 'code' => 'token', 'message' => lang('Your session expired. Reload the page and try again.')));
        exit();
    }

    $upload = (isset($_FILES['file']) && is_array($_FILES['file'])) ? $_FILES['file'] : array();

    if (!is_string($upload['tmp_name'] ?? null) || !is_uploaded_file($upload['tmp_name'])) {
        http_response_code(400);
        echo json_encode(array('status' => 'error', 'code' => 'file', 'message' => lang('Please select a file.')));
        exit();
    }

    // pg_contact_import_headings(): functions.php does not load it.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_import.php');

    // A workbook's sheet is chosen after the upload, so with more than one
    // sheet each is named with its units.
    $kind = pg_sheet_import_content_kind($upload['tmp_name'], (string) $upload['name']);
    $names = ($kind === '') ? array() : pg_sheet_import_question_sheets($upload['tmp_name'], $kind);
    $sheets = array();

    // The script sends the first part of a long CSV file. Its last line is
    // cut, maybe inside a letter, which no picked set could read.
    $whole = !empty($_POST['whole']);

    if (!$whole && ($kind === '')) {
        pg_products_import_whole_lines($upload['tmp_name']);
    }

    $read = null;

    // The first part of a long file may end inside a product's text, so what
    // it says about rows kept in one cell is left to the import.
    $told = function ($read) use ($whole) {
        $error = $read['error'] ?? '';

        if ($error === 'rows') {
            return $whole ? pg_csv_open_message($error, $read, pg_products_import_excel_advice()) : '';
        }

        return ($whole || ($error !== '')) ? pg_csv_set_told($read) : '';
    };

    foreach (pg_contact_import_headings($upload['tmp_name'], (string) $upload['name'], pg_csv_set_posted(), $read) as $sheet => $headings) {
        $sheets[(string) ($names[$sheet] ?? '')] = $headings;
    }

    echo json_encode(array(
        'status' => 'success',
        'html' => pg_products_import_units_html($sheets, $convert, pg_products_import_custom_labels(), pg_site_metric_units()),
        // Another part of a long file may be in another set than its first:
        // only a file read whole says what it was read as.
        'set' => $told($read)));
    exit();
}

/**
 * Cuts the first part of a CSV file back to its last whole line. A part of
 * one line, or in UTF-16, whose letters are more than one byte each, stays.
 *
 * @param string $path the uploaded part, changed in place
 * @return void
 */
function pg_products_import_whole_lines($path)
{
    $bytes = (string) @file_get_contents($path);
    $end = strrpos($bytes, "\n");

    if (($end !== false) && (pg_csv_utf16_mark_encoding(substr($bytes, 0, 4)) === '')) {
        @file_put_contents($path, substr($bytes, 0, $end + 1));
    }
}

// The script that asks it, printed after the form. Of a CSV file only the
// start is sent; a workbook is read whole. Without an answer nothing is
// shown, and the import itself still refuses a unit it does not know.
function pg_products_import_units_script($url)
{
    return '<script>
                (function () {
                    var box = document.getElementById("file");
                    var line = $("#import_units");
                    var set = document.getElementById("csv_set");
                    var setTold = document.getElementById("csv_set_told");
                    var asked = 0;
                    var ask = function () {
                        var turn = ++asked;
                        var file = (box.files && box.files.length) ? box.files[0] : null;
                        line.empty();
                        setTold.textContent = "";
                        if (!file) { return; }
                        file.slice(0, 4).arrayBuffer().then(function (head) {
                            var bytes = new Uint8Array(head);
                            var workbook = (bytes[0] === 0x50 && bytes[1] === 0x4B) || (bytes[0] === 0xD0 && bytes[1] === 0xCF);
                            var data = new FormData();
                            data.append("token", box.form.elements.token.value);
                            data.append("read_units", "1");
                            data.append(set.name, set.value);
                            data.append("whole", (workbook || (file.size <= 1048576)) ? "1" : "");
                            data.append("file", workbook ? file : file.slice(0, 1048576), file.name);
                            return fetch("' . escape_javascript($url) . '", { method: "POST", body: data, credentials: "same-origin" });
                        }).then(function (response) {
                            return response.json();
                        }).then(function (answer) {
                            if (turn !== asked) { return; }
                            line.html(answer.html || "");
                            setTold.textContent = answer.set || "";
                        }).catch(function () {});
                    };
                    box.addEventListener("change", ask);
                    set.addEventListener("change", ask);
                    // A file the browser put back on return to the page.
                    window.addEventListener("pageshow", ask);
                })();
            </script>';
}

// Turn an uploaded spreadsheet into a CSV file and return its path.
//
// $sheet is the worksheet to read, 0 for the first: a workbook with more
// than one sheet asks which (pg_sheet_import_workbook_ask(),
// includes/fn/sheet_import.php), counted as pg_sheet_names() counts them.
//
// $comma writes a number cell that would read as thousands where the decimal
// mark is a comma (1.234) with a comma (pg_products_import_figure()).
//
// Returns '' and fills $error when the file cannot be read. The caller owns
// the returned file and should unlink() it when the import is over.
function pg_products_import_to_csv($source_path, $file_name, &$error, $sheet = 0, $comma = false)
{
    $error = '';

    // By the file's content when its name says another format (a .xlsx
    // saved as .xls), as the sheet reader reads it.
    $kind = pg_sheet_file_kind($source_path, pg_sheet_kind($file_name));

    if ($kind == '') {
        $error = lang('The file was empty.');
        return '';
    }

    // A .xlsx keeps its own walk below: it is the format this software
    // exports, so an operator who takes the catalog out, edits it and brings
    // it back never leaves that path, and its rows are written as they go
    // past. The older Excel format and OpenDocument are read by the sheet
    // reader (includes/fn/sheet_read.php).
    if (($kind == 'xlsx') && class_exists('ZipArchive')) {
        return pg_products_import_xlsx_to_csv($source_path, $error, $sheet, $comma);
    }

    return pg_products_import_sheet_to_csv($source_path, $kind, $error, $sheet, $comma);
}

// A number cell's text for a reader whose decimal mark is a comma: a lone dot
// before three digits groups thousands there, so 1.234 is written 1,234. Any
// other number reads the same either way and stays as it is.
function pg_products_import_figure($text)
{
    return preg_match('/^-?[1-9][0-9]{0,2}\.[0-9]{3}$/', (string) $text) ? str_replace('.', ',', (string) $text) : (string) $text;
}

// Turn one sheet of a workbook (0 for the first) into the CSV the importer
// reads, through the sheet reader, and return its path.
//
// The rows are held until the sheet has been read to its end: a reader error
// late in the file drops what came before it, and every row is squared off
// to the widest one in the sheet, so a short line never reads the next
// column's value. An .ods is held to the reader's cell ceilings and an .xls
// is read whole by the reader anyway, so this costs no more than the file.
function pg_products_import_sheet_to_csv($source_path, $kind, &$error, $sheet = 0, $comma = false)
{
    $error = '';
    $reader_error = '';
    $rows = array();
    $width = 0;

    foreach (pg_sheet_rows($source_path, $kind, $reader_error, $sheet) as $cells) {

        $row = array();
        $filled = false;

        foreach ($cells as $cell) {

            $value = pg_sheet_cell_text($cell);

            if ($comma && is_array($cell) && (($cell['t'] ?? '') === 'n')) {
                $value = pg_products_import_figure($value);
            }

            if ($value !== '') {
                $filled = true;
            }

            $row[] = $value;
        }

        if (count($row) > $width) {
            $width = count($row);
        }

        // A row of empty cells is what a spreadsheet leaves behind when
        // somebody clears one, and the importer would read it as a product
        // with no name.
        if ($filled) {
            $rows[] = $row;
        }
    }

    if ($reader_error !== '') {
        $error = ($reader_error === 'large') ? lang('The file is too large.')
            : (($reader_error === 'sheet') ? lang('The file was empty.') : lang('The file could not be read.'));
        return '';
    }

    if (empty($rows)) {
        $error = lang('The file was empty.');
        return '';
    }

    $path = tempnam(sys_get_temp_dir(), 'pg_import_');

    if ($path === false) {
        $error = lang('The file could not be read.');
        return '';
    }

    $handle = fopen($path, 'w');

    if ($handle === false) {
        unlink($path);
        $error = lang('The file could not be read.');
        return '';
    }

    foreach ($rows as $row) {

        while (count($row) < $width) {
            $row[] = '';
        }

        pg_products_import_write_row($handle, $row);
    }

    fclose($handle);

    return $path;
}

// ── Reading a .xlsx without holding it ──────────────────────────────────────
//
// A worksheet is XML in a zip. XMLReader walks it an element at a time, so the
// memory cost is one row rather than one workbook, and the CSV is written as
// the rows go past.

// Which part of the zip holds the worksheet asked for, 0 for the first.
//
// Counted among worksheets only, a chart sheet left out, as the sheet
// question and the sheet reader count them (pg_office_xlsx_sheets()). When
// that list cannot be read, the first sheet is found below as before.
function pg_products_import_xlsx_sheet_part($zip, $sheet = 0)
{
    $worksheets = array();

    foreach (pg_office_xlsx_sheets($zip, $refused) as $entry) {
        if ($entry['type'] === 'worksheet') {
            $worksheets[] = $entry['part'];
        }
    }

    if ($worksheets && ($refused === '')) {
        return isset($worksheets[(int) $sheet]) ? $worksheets[(int) $sheet] : '';
    }

    if ((int) $sheet !== 0) {
        return '';
    }

    return pg_products_import_xlsx_first_part($zip);
}

// Which part of the zip holds the first sheet.
//
// Not assumed to be sheet1.xml: a workbook whose sheets have been reordered or
// deleted keeps the old file names, and the first tab can be sheet3.xml. The
// answer is in the workbook and its relationships, both small.
function pg_products_import_xlsx_first_part($zip)
{
    $book = $zip->getFromName('xl/workbook.xml');
    $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');

    if (($book === false) || ($rels === false)) {
        return '';
    }

    $previous = libxml_use_internal_errors(true);

    $book_xml = simplexml_load_string($book);
    $rels_xml = simplexml_load_string($rels);

    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    if (($book_xml === false) || ($rels_xml === false)) {
        return '';
    }

    $sheet_id = '';

    foreach ($book_xml->sheets->sheet as $sheet) {

        foreach ($sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships') as $name => $value) {

            if ($name == 'id') {
                $sheet_id = (string) $value;
            }
        }

        break;
    }

    if ($sheet_id == '') {
        return '';
    }

    foreach ($rels_xml->Relationship as $relationship) {

        if (((string) $relationship['Id']) != $sheet_id) {
            continue;
        }

        $target = (string) $relationship['Target'];

        // Targets are written relative to xl/, and sometimes absolutely.
        return (substr($target, 0, 1) == '/')
            ? ltrim($target, '/')
            : ('xl/' . $target);
    }

    return '';
}

// The shared string table, as a plain list, or false when the table unpacks
// past the size the package declares for it (a damaged or doctored file).
//
// Excel writes every text value once here and refers to it by number, so a
// sheet of thirty thousand products with a repeated brand name holds the name
// once. Read with XMLReader rather than SimpleXML for the same reason as the
// sheet: the table of a large workbook is itself large. The stream stops at
// the declared size (pg_zip_entry_uri()); it would otherwise read on to
// whatever the entry inflates to.
function pg_products_import_xlsx_strings($path, $part)
{
    $strings = array();

    // A workbook this software wrote carries its text inline and has no table
    // at all, so its absence is the ordinary case rather than a fault.
    if ($part == '') {
        return $strings;
    }

    $reader = new XMLReader();

    if ($reader->open(pg_zip_entry_uri($path, $part, max(0, pg_zip_entry_size($path, $part)))) == false) {
        return $strings;
    }

    $previous = libxml_use_internal_errors(true);

    while ($reader->read()) {

        // By the local name, as the preview reads a workbook: Open XML SDK
        // writes x:si with a namespace prefix.
        if (($reader->nodeType != XMLReader::ELEMENT) || ($reader->localName != 'si')) {
            continue;
        }

        // A single <si> can be split into several <r> runs when part of the
        // text is styled differently; every text node inside it is joined,
        // which is what the cell reads as. Read node by node rather than
        // with XMLReader::readString, which builds the element as a tree in
        // libxml's memory first (memory_limit does not count it). No length
        // limit, as before.
        $strings[] = pg_office_reader_text($reader, PHP_INT_MAX);
    }

    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    $reader->close();

    return pg_zip_entry_overran() ? false : $strings;
}

// The style numbers that mean "this number is a date".
//
// A date in a spreadsheet is a day count, and only the cell's number format
// says otherwise. Formats 14 to 22 and 45 to 47 are the built-in date and time
// ones; anything an operator defined themselves is judged by whether the
// pattern mentions a day, month or year.
function pg_products_import_xlsx_date_styles($zip)
{
    $dates = array();

    // Where the workbook's relationships name it (pg_sheet_xlsx_part()).
    $part = pg_sheet_xlsx_part($zip, 'styles', 'xl/styles.xml');
    $styles = ($part === '') ? false : $zip->getFromName($part);

    if ($styles === false) {
        return $dates;
    }

    $previous = libxml_use_internal_errors(true);
    $xml = simplexml_load_string($styles);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    if ($xml === false) {
        return $dates;
    }

    $custom = array();

    if (isset($xml->numFmts)) {

        foreach ($xml->numFmts->numFmt as $format) {

            $code = strtolower((string) $format['formatCode']);

            // The letters that only appear in a date or time pattern. Stripped
            // of anything quoted first, so a currency format with the word
            // "day" in its suffix is not mistaken for one.
            $code = preg_replace('/"[^"]*"/', '', $code);
            $code = preg_replace('/\[[^\]]*\]/', '', $code);

            if (preg_match('/[dmyhs]/', $code)) {
                $custom[(int) $format['numFmtId']] = true;
            }
        }
    }

    if (!isset($xml->cellXfs)) {
        return $dates;
    }

    $index = 0;

    foreach ($xml->cellXfs->xf as $xf) {

        $format_id = (int) $xf['numFmtId'];

        if ((($format_id >= 14) && ($format_id <= 22)) ||
            (($format_id >= 45) && ($format_id <= 47)) ||
            (isset($custom[$format_id]))) {

            $dates[$index] = true;
        }

        $index++;
    }

    return $dates;
}

// A cell reference as a column number: A1 is 0, B1 is 1, AA1 is 26.
function pg_products_import_xlsx_column($reference)
{
    $number = 0;

    for ($index = 0; $index < strlen($reference); $index++) {

        $character = $reference[$index];

        if (($character < 'A') || ($character > 'Z')) {
            break;
        }

        $number = ($number * 26) + (ord($character) - 64);
    }

    return ($number > 0) ? ($number - 1) : 0;
}

// A .xlsx cell's day count as the date the importer's columns are written in.
function pg_products_import_xlsx_date($serial, $date1904 = false)
{
    // Day 0 is 30 December 1899. A day of a workbook counting from 1904 is
    // moved to that count, as are Excel's days before 1 March 1900; a time
    // alone, under one day, stays (pg_sheet_xlsx_cell(), the sheet reader).
    $serial = ($date1904 && ((float) $serial >= 1)) ? ((float) $serial + 1462) : pg_sheet_excel_serial($serial);
    $stamp = ((float) $serial - 25569) * 86400;

    return gmdate(((((float) $serial) == floor((float) $serial)) ? 'Y-m-d' : 'Y-m-d H:i:s'), (int) round($stamp));
}

// Turn a .xlsx into the CSV the importer reads, and return its path.
function pg_products_import_xlsx_to_csv($source_path, &$error, $sheet = 0, $comma = false)
{
    pg_office_load();

    $error = '';

    $zip = new ZipArchive();

    if ($zip->open($source_path) !== true) {
        $error = lang('The file could not be read.');
        return '';
    }

    $part = pg_products_import_xlsx_sheet_part($zip, $sheet);

    if (($part == '') || ($zip->locateName($part) === false)) {
        $zip->close();
        $error = lang('The file could not be read.');
        return '';
    }

    $date_styles = pg_products_import_xlsx_date_styles($zip);
    $zero_styles = pg_sheet_xlsx_zero_styles($zip, pg_sheet_xlsx_part($zip, 'styles', 'xl/styles.xml'));

    $strings_part = pg_sheet_xlsx_part($zip, 'sharedstrings', 'xl/sharedStrings.xml');
    $date1904 = pg_office_xlsx_date1904((string) pg_zip_entry_contents($zip, pg_sheet_xlsx_workbook($zip)['part'], PG_OFFICE_MAX_DOM, $unread));

    $zip->close();

    $strings = pg_products_import_xlsx_strings($source_path, $strings_part);

    if ($strings === false) {
        $error = lang('The file could not be read.');
        return '';
    }

    $reader = new XMLReader();

    // The sheet, too, is read no further than its declared size.
    if ($reader->open(pg_zip_entry_uri($source_path, $part, max(0, pg_zip_entry_size($source_path, $part)))) == false) {
        $error = lang('The file could not be read.');
        return '';
    }

    $path = tempnam(sys_get_temp_dir(), 'pg_import_');

    if ($path === false) {
        $reader->close();
        $error = lang('The file could not be read.');
        return '';
    }

    $handle = fopen($path, 'w');

    if ($handle === false) {
        $reader->close();
        unlink($path);
        $error = lang('The file could not be read.');
        return '';
    }

    $written = 0;
    $width = 0;
    $too_wide = false;

    // A sheet cut at its declared size ends in a parser error; it is answered
    // below, not printed as a warning.
    $previous = libxml_use_internal_errors(true);

    while ($reader->read()) {

        if (($reader->nodeType != XMLReader::ELEMENT) || ($reader->localName != 'row')) {
            continue;
        }

        $row = array();
        $filled = false;
        $depth = $reader->depth;
        $has_cells = !$reader->isEmptyElement;
        $next_column = 0;

        // The row's own cells, each read node by node
        // (pg_office_xlsx_cell_parts()). A row is never built as a tree:
        // XMLReader::readOuterXml would build it in libxml's memory, which
        // memory_limit does not count, and one row a few kilobytes long on
        // disk can unpack to millions of nodes. The cells are still all
        // held for the row, because a cell can be missing and the row has
        // to line up with its heading.
        while ($has_cells && $reader->read() && ($reader->depth > $depth)) {

            if (($reader->nodeType != XMLReader::ELEMENT) || ($reader->depth != $depth + 1) || ($reader->localName != 'c')) {
                continue;
            }

            // The reference is optional (ECMA-376): a cell without one is the
            // column after the last, as the sheet reader reads it. A column
            // past the reader's last refuses the file: the gap before it
            // would be filled with empty cells, millions for a doctored one.
            $reference = (string) $reader->getAttribute('r');
            $column = ($reference !== '') ? pg_products_import_xlsx_column($reference) : $next_column;
            $next_column = $column + 1;

            if ($column >= PG_SHEET_MAX_COLUMNS) {
                $too_wide = true;
                break 2;
            }

            $type = (string) $reader->getAttribute('t');
            $style = (int) $reader->getAttribute('s');
            $cell = pg_office_xlsx_cell_parts($reader);
            $value = '';

            switch ($type) {

                case 's':
                    $index = (int) $cell['v'];
                    $value = isset($strings[$index]) ? $strings[$index] : '';
                    break;

                case 'inlineStr':
                    $value = $cell['is'] ? $cell['t'] : '';

                    // Styled runs again: the text is in <r><t> rather than <t>.
                    if (($value == '') && $cell['r']) {
                        $value = $cell['runs'];
                    }

                    break;

                case 'b':
                    $value = ($cell['v'] == '1') ? '1' : '0';
                    break;

                default:
                    $value = $cell['v'];

                    if (($value != '') && (is_numeric($value))) {

                        if (isset($date_styles[$style])) {
                            $value = pg_products_import_xlsx_date($value, $date1904);
                        } elseif (isset($zero_styles[$style])) {
                            // A code or barcode shown with leading zeros.
                            $padded = pg_sheet_zero_pad(array('t' => 'n', 'v' => (string) $value), $zero_styles[$style]);
                            $value = $padded['v'];
                        } else {
                            // A formula's 17-digit result as the sheet shows it.
                            $value = pg_sheet_number_text($value);
                            $value = $comma ? pg_products_import_figure($value) : $value;
                        }
                    }

                    break;
            }

            // Missing cells are not written at all in a sparse sheet, so the
            // gaps are filled here rather than assumed away.
            while (count($row) < $column) {
                $row[] = '';
            }

            $row[$column] = $value;

            if ($value !== '') {
                $filled = true;
            }
        }

        if (!$filled) {
            continue;
        }

        // Every row is squared off to the widest one seen, which in practice
        // is the heading row: fgetcsv() gives the importer whatever the line
        // holds, and a short line would read the next column's value.
        if (count($row) > $width) {
            $width = count($row);
        }

        while (count($row) < $width) {
            $row[] = '';
        }

        ksort($row);

        pg_products_import_write_row($handle, $row);
        $written++;
    }

    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    $reader->close();
    fclose($handle);

    // A sheet that unpacks past its declared size is a damaged or doctored
    // file; what was read of it is not imported.
    if ($too_wide || pg_zip_entry_overran()) {
        unlink($path);
        $error = lang('The file could not be read.');
        return '';
    }

    if ($written == 0) {
        unlink($path);
        $error = lang('The file was empty.');
        return '';
    }

    return $path;
}
