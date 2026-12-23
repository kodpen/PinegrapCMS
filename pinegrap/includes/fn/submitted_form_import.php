<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The cell rules of Import Submitted Forms (import_submitted_forms.php):
 * how one CSV cell becomes the form_data values of a field, and which
 * stored record, product or page a collection field's cell may name.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// How a cell is read as a date, a time or a number.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/import_cell.php');

/**
 * The values one imported cell stores for a field (not a file upload), or
 * the reason it stores none. The export's formula guard is taken off; a
 * date, date and time or time and a collection's number are stored as the
 * add screen stores them (pg_submitted_form_import_number()); a
 * check box group or multiple pick list stores one value per item; a
 * reference, product or page field keeps only what $exists accepts. Pure
 * but for $exists.
 *
 * @param mixed         $cell
 * @param array         $field  'type', 'multiple', 'kind' (pg_coll_field_kinds()' kind or ''),
 *                              'options' (the option values, pg_submitted_form_option_values())
 * @param callable|null $exists code => whether the field may name it; null for a field that names nothing
 * @return array 'values' => list of strings, 'problem' => '' | 'date' | 'number' | 'choice'
 */
function pg_submitted_form_import_values($cell, $field, $exists = null)
{
    $type = (string) ($field['type'] ?? '');
    $data = pg_csv_formula_unguard((string) $cell);

    $converted = pg_submitted_form_import_value($data, $type);
    if ($converted === null) {
        return array('values' => array(), 'problem' => 'date');
    }
    $data = $converted;

    // A collection's number field sorts and filters by the stored text, so
    // '12,5' must be stored as '12.5' (it sorted as 12).
    if ((string) ($field['kind'] ?? '') === 'number') {
        $number = pg_submitted_form_import_number($data);
        if ($number === null) {
            return array('values' => array(), 'problem' => 'number');
        }
        $data = $number;
    }

    $values = array($data);

    if (
        ((($type === 'pick list') && ((int) ($field['multiple'] ?? 0) === 1)) || ($type === 'check box'))
        && (mb_strpos($data, ',') !== false)
    ) {
        $values = pg_submitted_form_import_split($data, (array) ($field['options'] ?? array()));
    }

    // A reference, product or page field names a record, product or page
    // by its code: one that is not there, or one of another form, is not
    // stored, so the record does not point at the wrong thing.
    if (($exists !== null) && in_array((string) ($field['kind'] ?? ''), array('reference', 'product', 'page'), true)) {
        foreach ($values as $value) {
            foreach (explode(',', $value) as $code) {
                $code = trim($code);
                if (($code !== '') && !call_user_func($exists, $code)) {
                    return array('values' => array(), 'problem' => 'choice');
                }
            }
        }
    }

    return array('values' => $values, 'problem' => '');
}

/**
 * An imported cell of a date, date and time or time field as the add screen
 * stores it: '2026-12-20', '2026-12-20 17:05', '17:05'
 * (pg_import_cell_date(), pg_import_cell_time()). An empty cell is ''; a
 * value that is no real date or time is null, so the caller leaves the field
 * empty and names the line: a date field takes no time but midnight, a date
 * and time field needs one. Other field types are returned as they are.
 *
 * @param mixed  $value
 * @param string $type the form field's type
 * @return string|null
 */
function pg_submitted_form_import_value($value, $type)
{
    $value = (string) $value;

    if (!in_array($type, array('date', 'date and time', 'time'), true)) {
        return $value;
    }

    if (trim($value) === '') {
        return '';
    }

    if ($type === 'time') {
        return pg_import_cell_time($value);
    }

    $read = pg_import_cell_date($value);

    if ($read === null) {
        return null;
    }

    if ($type === 'date') {
        return (($read['time'] === '') || ($read['time'] === '00:00')) ? $read['date'] : null;
    }

    return ($read['time'] !== '') ? $read['date'] . ' ' . $read['time'] : null;
}

/**
 * An imported cell of a collection's number field as the add screen stores
 * it (pg_coll_number_value()), or null when it is no number. A lone point is
 * always the decimal mark: the export and a workbook's number cell write
 * 1.234 so on every site. A lone comma before three digits groups thousands
 * where the site's decimal mark is the point.
 *
 * @param string    $text
 * @param bool|null $comma whether the site's decimal mark is a comma, null to read it
 * @return string|null
 */
function pg_submitted_form_import_number($text, $comma = null)
{
    if ($comma === null) {
        $comma = (pg_number_separators()['decimal'] === ',');
    }

    $number = pg_import_cell_number($text, $comma ? '' : ',');

    // What the reader leaves ('5.', an empty cell) is the add screen's rule.
    return pg_coll_number_value(($number === null) ? $text : $number);
}

/**
 * Whether a reference, product or page field may name $code, by the rule
 * of its choices (pg_coll_reference_options(), pg_coll_product_options(),
 * pg_coll_page_options()) but without their 500 most recent: a completed
 * record of the form it points into, an enabled product out of the Recycle
 * Bin, a page of a live folder the user may view.
 *
 * @param array  $kind pg_coll_field_kinds() entry: 'kind', 'reference_page_id'
 * @param string $code
 * @return bool
 */
function pg_submitted_form_import_choice_exists($kind, $code)
{
    static $cache = array();

    $name = (string) ($kind['kind'] ?? '');
    $page_id = (int) ($kind['reference_page_id'] ?? 0);
    $code = trim((string) $code);
    $key = $name . ':' . $page_id . ':' . $code;

    if (isset($cache[$key])) {
        return $cache[$key];
    }

    $found = false;

    if ($name === 'reference') {
        // A reference whose form is gone points nowhere and is not checked,
        // as on the add screen (pg_coll_kind_options() gives null).
        $found = ($page_id <= 0) || ((int) db_value(
            "SELECT COUNT(*) FROM forms WHERE (page_id = '" . $page_id . "') AND (complete = 1) AND (reference_code = '" . escape($code) . "')") > 0);

    } elseif (ctype_digit($code) && ($name === 'product')) {
        $binned = pg_schema_has('products', 'recycled') ? " AND (products.recycled = '0')" : '';
        $found = (int) db_value("SELECT COUNT(*) FROM products WHERE (id = '" . escape($code) . "') AND (enabled = '1')" . $binned) > 0;

    } elseif (ctype_digit($code) && ($name === 'page')) {
        $folder = db_value(
            "SELECT page.page_folder
            FROM page
            INNER JOIN folder ON folder.folder_id = page.page_folder
            WHERE (page.page_id = '" . escape($code) . "') AND (folder.folder_archived = '0')" . pg_designer_not_binned_sql('page.page_folder'));
        $found = ($folder !== null) && check_view_access((int) $folder);
    }

    return $cache[$key] = $found;
}

/**
 * The items of a check box group's or multiple pick list's cell, which the
 * export joins with ', '. An option whose value holds a comma stays one
 * item: the longest run of pieces that is an option's value is taken
 * first, and a piece of no option is an item of its own. Pure.
 *
 * @param string $cell
 * @param array  $options the field's option values
 * @return array of trimmed strings
 */
function pg_submitted_form_import_split($cell, $options)
{
    $known = array();
    foreach ($options as $option) {
        $known[trim((string) $option)] = true;
    }

    $parts = explode(',', (string) $cell);
    $count = count($parts);
    $values = array();

    for ($start = 0; $start < $count; $start += $take) {
        $take = 1;

        for ($length = $count - $start; $length > 1; $length--) {
            if (isset($known[trim(implode(',', array_slice($parts, $start, $length)))])) {
                $take = $length;
                break;
            }
        }

        $values[] = trim(implode(',', array_slice($parts, $start, $take)));
    }

    return $values;
}

/**
 * The next row of the import's file, false at its end. No length cap: with
 * fgetcsv()'s 100,000, an unquoted cell longer than that was cut, and the
 * rest of its line came in as a record of its own.
 *
 * @param resource $handle    pg_csv_open()
 * @param string   $separator pg_csv_read_separator()
 * @return array|false
 */
function pg_submitted_form_import_row($handle, $separator)
{
    return fgetcsv($handle, 0, $separator, '"', '\\');
}

/**
 * The field a column's heading fills, from the form's fields of that name
 * as the database compares it (no case, no diacritics); null for none. An
 * information block holds no answer, so no column fills it, as Add
 * Submitted Form writes none for it. The heading is read trimmed: "name,
 * city" written by hand left the city column out. Pure.
 *
 * @param array  $matches form_fields rows: id, name, type, ...
 * @param string $heading
 * @return array|null
 */
function pg_submitted_form_import_field($matches, $heading)
{
    $rows = array();
    foreach ((array) $matches as $row) {
        if ((string) ($row['type'] ?? '') !== 'information') {
            $rows[] = $row;
        }
    }

    return pg_field_form_pick_by_name($rows, trim((string) $heading));
}

/**
 * Why a form picker has nothing to choose: a User who may edit no form's
 * folder is told so and who opens one; anybody else has no form yet. ''
 * while there is a form to choose. Pure.
 *
 * @param int|string $role  the user's role
 * @param int        $forms how many forms the picker offers
 * @return string plain text, not escaped
 */
function pg_form_picker_empty_reason($role, $forms)
{
    if ((int) $forms > 0) {
        return '';
    }

    return ((int) $role < 3)
        ? lang('No form yet.')
        : lang('No form is in a folder you may edit. A manager gives you the folder on your user account.');
}

/**
 * Which column of the file fills which field of the form, by the headings,
 * and the headings that fill none. The import and the question about the
 * file's dates read it alike.
 *
 * @param int   $page_id    the custom form's page
 * @param array $columns    the heading row
 * @param array $rows_kinds pg_coll_field_kinds() of the form
 * @return array 'fields' => list of id, name, type, wysiwyg, multiple,
 *               options and key (the column's index), 'unknown', 'repeated'
 *               and 'rows' => lists of headings, 'status_key' => the
 *               export's status column or false
 */
function pg_submitted_form_import_map($page_id, $columns, $rows_kinds)
{
    $fields = array();
    // Headings that name no field of the form, named in the result.
    $unknown_headings = array();
    // Headings of a field an earlier column already fills, left out.
    $repeated_headings = array();
    // Headings of a rows field: its codes would make the record take
    // over another record's rows, so the column is left out.
    $rows_headings = array();
    $mapped_field_ids = array();

    // A file the export wrote starts with the record's own columns
    // (status, reference code…): they fill no field, even one of the same
    // name, and the status column says whether the record is complete.
    $fixed_columns = pg_submitted_form_import_fixed_columns($columns);
    $status_key = $fixed_columns ? array_search('status', pg_submitted_form_export_columns(), true) : false;

    // loop through all column field names in order to determine which columns have valid field names
    foreach ($columns as $key => $field_name) {
        if ($key < $fixed_columns) {
            continue;
        }

        // A space after the separator ("name, city") is no part of the
        // field's name: the column was left out.
        $field_name = trim((string) $field_name);

        // get field id from field name if a field exists
        $query =
            "SELECT
                id,
                name,
                type,
                wysiwyg,
                multiple
            FROM form_fields
            WHERE
                (page_id = ?)
                AND (name = ?)
            ORDER BY id";
        $result = db_q($query, array((string) $page_id, (string) $field_name)) or output_error('Query failed.');

        // The name matches by the column's collation (no case, no
        // diacritics): a 'klasör' heading must fill the 'klasör' field,
        // not a 'klasor' field read first. An information block is
        // filled by no column.
        $matches = array();
        while ($match = mysqli_fetch_assoc($result)) {
            $matches[] = $match;
        }
        $row = pg_submitted_form_import_field($matches, $field_name);

        // One column fills a field: a second column of the same field
        // would add its value next to the first one's.
        if ($row && pg_coll_is_rows_field($row['id'], $rows_kinds)) {
            $rows_headings[] = $field_name;

        } elseif ($row && isset($mapped_field_ids[$row['id']])) {
            $repeated_headings[] = $field_name;

        // if a field was found, then add to fields array
        } elseif ($row) {
            $field_id = $row['id'];
            $mapped_field_ids[$field_id] = true;
            
            // A check box group's or multiple pick list's option values
            // keep an option holding a comma one item.
            $options = (($row['type'] == 'check box') || ($row['type'] == 'pick list')) ? pg_submitted_form_option_values($field_id) : array();

            $fields[] =
                array(
                    'options' => $options,
                    'id' => $field_id,
                    'name' => $row['name'],
                    'type' => $row['type'],
                    'wysiwyg' => $row['wysiwyg'],
                    'multiple' => $row['multiple'],
                    'key' => $key
                );
        } else {
            $unknown_headings[] = $field_name;
        }
    }

    return array(
        'fields'     => $fields,
        'unknown'    => $unknown_headings,
        'repeated'   => $repeated_headings,
        'rows'       => $rows_headings,
        'status_key' => $status_key,
    );
}

/**
 * Whether a cell is stored as a date that would be another day with day and
 * month the other way round: 05.04.2026, but not 29.10.2026, 05.05.2026 or
 * a date written year first. Pure but for DATE_FORMAT.
 *
 * @param mixed  $cell
 * @param string $type the form field's type
 * @return bool
 */
function pg_submitted_form_import_date_two_ways($cell, $type)
{
    if (!in_array($type, array('date', 'date and time'), true)) {
        return false;
    }

    $text = trim(pg_csv_formula_unguard((string) $cell));
    $turned = preg_replace('/^([0-9]{1,2})(\s*[-,\/.]\s*)([0-9]{1,2})(?=\s*[-,\/.]\s*[0-9]{4})/', '$3$2$1', $text);
    $read = pg_submitted_form_import_value($text, $type);
    $other = pg_submitted_form_import_value($turned, $type);

    return ((string) $read !== '') && ((string) $other !== '') && ($read !== $other);
}

/**
 * Whether a date column of the file holds a date that can be read both ways
 * (pg_submitted_form_import_date_two_ways()). Reads no further than the
 * first one. Pure but for $types.
 *
 * @param iterable $rows  the file's rows, the headings first
 * @param callable $types headings => column index => type of the field it fills
 * @return bool
 */
function pg_submitted_form_import_reads_two_ways($rows, $types)
{
    $columns = null;

    foreach ($rows as $row) {
        if ($columns === null) {
            $columns = $types($row);
            continue;
        }

        foreach ($columns as $key => $type) {
            if (pg_submitted_form_import_date_two_ways($row[$key] ?? '', $type)) {
                return true;
            }
        }
    }

    return false;
}

/**
 * The tables of an uploaded file, each as its rows with the headings first:
 * one for a CSV file, one a sheet for a workbook, whose sheet is chosen
 * after the upload. A file that cannot be read gives none.
 *
 * @param string $path the file on disk
 * @param string $name its name
 * @return Generator of iterables of rows
 */
function pg_submitted_form_import_tables($path, $name)
{
    $kind = pg_sheet_import_content_kind($path, $name);

    if ($kind === '') {
        $handle = pg_csv_open($path, $error);

        if ($handle) {
            $separator = pg_csv_read_separator($handle);
            $rows = function () use ($handle, $separator) {
                while ($row = pg_submitted_form_import_row($handle, $separator)) {
                    yield $row;
                }
            };
            yield $rows();
            fclose($handle);
        }

        return;
    }

    foreach (array_keys(pg_sheet_names($path, $kind, $error)) as $sheet) {
        $rows = function () use ($path, $kind, $sheet) {
            $started = false;

            foreach (pg_sheet_rows($path, $kind, $error, $sheet) as $cells) {
                $row = array_map('pg_sheet_cell_text', $cells);
                // The first row with text is the header (pg_sheet_import_csv()).
                $started = $started || !pg_csv_row_blank($row);

                if ($started) {
                    yield $row;
                }
            }
        };
        yield $rows();
    }
}

/**
 * Answers the screen's question about the posted file and form in JSON and
 * ends the request: 'two_ways' says whether the file has dates for the form
 * that can be read both ways. The token is checked here, as a refusal must
 * be JSON as well. A form the user may not edit answers no.
 *
 * @return void
 */
function pg_submitted_form_import_answer_dates()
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

    $page_id = is_string($_POST['custom_form_page_id'] ?? null) ? (int) $_POST['custom_form_page_id'] : 0;
    $folder = db_value("SELECT page.page_folder FROM page WHERE (page.page_id = '" . $page_id . "') AND " . pg_form_page_sql('page'));
    $two_ways = false;

    if ($folder && check_edit_access((int) $folder)) {
        $types = function ($columns) use ($page_id) {
            return array_column(pg_submitted_form_import_map($page_id, $columns, pg_coll_field_kinds($page_id))['fields'], 'type', 'key');
        };

        foreach (pg_submitted_form_import_tables($upload['tmp_name'], (string) $upload['name']) as $rows) {
            if (pg_submitted_form_import_reads_two_ways($rows, $types)) {
                $two_ways = true;
                break;
            }
        }
    }

    echo json_encode(array('status' => 'success', 'two_ways' => $two_ways));
    exit();
}

/**
 * The script that shows the date order's line (#submitted_form_import_dates),
 * printed after the form.
 *
 * @return string HTML
 */
function pg_submitted_form_import_dates_script()
{
    return '<script>
                // Asks the server whether the chosen file has dates for the
                // chosen form that can be read both ways, and shows the line
                // that names the date order. Without an answer it is shown:
                // it is true of any file.
                (function () {
                    var box = document.getElementById("file");
                    var picker = document.getElementById("custom_form_page_id");
                    var line = document.getElementById("submitted_form_import_dates");
                    var asked = 0;
                    var ask = function () {
                        var turn = ++asked;
                        var file = (box.files && box.files.length) ? box.files[0] : null;
                        line.hidden = true;
                        if (!file || (picker.value === "")) { return; }
                        var data = new FormData();
                        data.append("token", box.form.elements.token.value);
                        data.append("read_dates", "1");
                        data.append("custom_form_page_id", picker.value);
                        data.append("file", file, file.name);
                        fetch("import_submitted_forms.php", { method: "POST", body: data, credentials: "same-origin" }).then(function (response) {
                            return response.json();
                        }).then(function (answer) {
                            if (turn === asked) { line.hidden = (answer.two_ways === false); }
                        }).catch(function () {
                            if (turn === asked) { line.hidden = false; }
                        });
                    };
                    box.addEventListener("change", ask);
                    picker.addEventListener("change", ask);
                    // A file the browser put back on return to the page.
                    window.addEventListener("pageshow", ask);
                })();
            </script>';
}
