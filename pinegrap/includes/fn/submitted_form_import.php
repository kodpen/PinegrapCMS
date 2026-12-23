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
