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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/import_dates.php');

/**
 * The values one imported cell stores for a field (not a file upload), or
 * the reason it stores none. The export's formula guard is taken off; a
 * date, date and time or time and a collection's number are stored as the
 * add screen stores them (pg_submitted_form_import_number()); a
 * check box group or multiple pick list stores one value per item; a
 * reference, product or page field keeps only what $code_of finds, written
 * as it gives it. Pure but for $code_of.
 *
 * @param mixed         $cell
 * @param array         $field  'type', 'multiple', 'kind' (pg_coll_field_kinds()' kind or ''),
 *                              'options' (the option values, pg_submitted_form_option_values()),
 *                              'labels' (option value => label, pg_submitted_form_import_choices()),
 *                              'rules' (for its "Other" option)
 * @param callable|null $code_of code => the code or id as its record has it, null for one the field may not
 *                              name (pg_submitted_form_import_choice_code()); null for a field that names nothing
 * @return array 'values' => list of strings, 'problem' => '' | 'date' | 'number' | 'duration' | 'choice'
 */
function pg_submitted_form_import_values($cell, $field, $code_of = null)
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
        $number = pg_submitted_form_import_number(pg_import_cell_minus($data));
        if ($number === null) {
            return array('values' => array(), 'problem' => 'number');
        }
        $data = $number;
    }

    // A length is kept only as every other door stores it (duration_field.php).
    $unit = pg_duration_unit($field['kind'] ?? '');

    if ($unit !== '') {
        $data = pg_duration_read($data, $unit);

        if ($data === null) {
            return array('values' => array(), 'problem' => 'duration');
        }
    }

    $values = array($data);

    if (
        ((($type === 'pick list') && ((int) ($field['multiple'] ?? 0) === 1)) || ($type === 'check box'))
        && (mb_strpos($data, ',') !== false)
    ) {
        // A label that holds a comma, typed in another case, is one option.
        $whole = pg_submitted_form_import_choices($values, $field);
        $other = pg_cf_field_other($field);
        $values = ($whole !== $values) ? $whole : pg_submitted_form_import_split($data, array_merge(
            (array) ($field['options'] ?? array()),
            array_map('pg_submitted_form_import_label_text', array_values((array) ($field['labels'] ?? array())))),
            ($other !== null) ? pg_cf_other_labels($other) : array());
    }

    $values = pg_submitted_form_import_choices($values, $field);

    // A reference, product or page field names a record, product or page
    // by its code: one that is not there, or one of another form, is not
    // stored, so the record does not point at the wrong thing. One written
    // in other letter case, or an id with zeros before it, is stored as its
    // record has it: the screens and the lists compare it exactly.
    if (($code_of !== null) && in_array((string) ($field['kind'] ?? ''), array('reference', 'product', 'page'), true)) {
        foreach ($values as $i => $value) {
            $parts = explode(',', $value);

            foreach ($parts as $j => $part) {
                $code = trim($part);

                if ($code === '') {
                    continue;
                }

                $found = call_user_func($code_of, $code);

                if ($found === null) {
                    return array('values' => array(), 'problem' => 'choice');
                }

                $parts[$j] = str_replace($code, (string) $found, $part);
            }

            $values[$i] = implode(',', $parts);
        }
    }

    return array('values' => $values, 'problem' => '');
}

/**
 * Whether a time of day in a file has seconds a Time field does not keep:
 * 01:59:07, not 17:05:00. A race's finish times came in as hours and minutes
 * without a word. Pure.
 *
 * @param string $text
 * @return bool
 */
function pg_submitted_form_import_seconds($text)
{
    return preg_match('/(?:^|\s)[0-9]{1,2}:[0-9]{1,2}:([0-9]{1,2})(?:\s|$)/', trim((string) $text), $match) && ((int) $match[1] > 0);
}

/**
 * An imported cell of a date, date and time or time field as the add screen
 * stores it: '2026-12-20', '2026-12-20 17:05', '17:05'
 * (pg_import_cell_date(), pg_import_cell_time()). An empty cell is '', and
 * so is a date of zeros only (pg_date_input_zero()); a value that is no real
 * date or time is null, so the caller leaves the field empty and names the
 * line: a date field takes no time but midnight, a date and time field needs
 * one. Other field types are returned as they are.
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

    if (pg_date_input_zero($value)) {
        return '';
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
 * A typed number that can be read two ways: on a page whose decimal mark is
 * a comma, 250.000 is 250000 with its thousands marked or 250 with three
 * decimals. Pure with $comma given.
 *
 * @param string    $text
 * @param bool|null $comma whether the page's decimal mark is a comma, null to read it
 * @return array|null how to write the one and the other without doubt
 *                    ('250000', '250,000'), null for a number read one way
 */
function pg_submitted_form_number_ways($text, $comma = null)
{
    if (!preg_match('/^([-+]?)([1-9][0-9]{0,2})\.([0-9]{3})$/', trim((string) $text), $match)) {
        return null;
    }

    if ($comma === null) {
        $comma = (pg_number_separators()['decimal'] === ',');
    }

    $sign = ($match[1] === '-') ? '-' : '';

    return $comma ? array($sign . $match[2] . $match[3], $sign . $match[2] . ',' . $match[3]) : null;
}

/**
 * What a form says about such a number, '' for a number read one way.
 *
 * @param string    $label the field's label
 * @param string    $text
 * @param bool|null $comma
 * @return string
 */
function pg_submitted_form_number_ways_message($label, $text, $comma = null)
{
    $ways = pg_submitted_form_number_ways($text, $comma);

    return ($ways === null) ? '' : lang(array('string' => 'Please write {var:1} as {var:2}, or as {var:3} if a fraction is meant.', 'vars' => array($label, $ways[0], $ways[1])));
}

/**
 * The code or id of what a reference, product or page field names with
 * $code, as the record itself has it, null when it may not name it: by the rule
 * of its choices (pg_coll_reference_options(), pg_coll_product_options(),
 * pg_coll_page_options()) but without their 500 most recent: a completed
 * record of the form it points into, an enabled product out of the Recycle
 * Bin, a page of a live folder the user may view. The database compares a
 * code without its letter case and an id as a number.
 *
 * @param array  $kind pg_coll_field_kinds() entry: 'kind', 'reference_page_id'
 * @param string $code
 * @return string|null
 */
function pg_submitted_form_import_choice_code($kind, $code)
{
    static $cache = array();

    $name = (string) ($kind['kind'] ?? '');
    $page_id = (int) ($kind['reference_page_id'] ?? 0);
    $code = trim((string) $code);
    $key = $name . ':' . $page_id . ':' . $code;

    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }

    $found = null;

    if ($name === 'reference') {
        // A reference whose form is gone points nowhere and is not checked,
        // as on the add screen (pg_coll_kind_options() gives null).
        $found = ($page_id <= 0) ? $code : db_value(
            "SELECT reference_code FROM forms WHERE (page_id = '" . $page_id . "') AND (complete = 1) AND (reference_code = '" . escape($code) . "') LIMIT 1");

    } elseif (ctype_digit($code) && ($name === 'product')) {
        $binned = pg_schema_has('products', 'recycled') ? " AND (products.recycled = '0')" : '';
        $found = db_value("SELECT id FROM products WHERE (id = '" . escape($code) . "') AND (enabled = '1')" . $binned);

    } elseif (ctype_digit($code) && ($name === 'page')) {
        $page = db_item(
            "SELECT page.page_id, page.page_folder
            FROM page
            INNER JOIN folder ON folder.folder_id = page.page_folder
            WHERE (page.page_id = '" . escape($code) . "') AND (folder.folder_archived = '0')" . pg_designer_not_binned_sql('page.page_folder'));
        $found = (is_array($page) && $page && pg_page_view_access($page['page_id'], $page['page_folder'])) ? $page['page_id'] : null;
    }

    return $cache[$key] = (is_scalar($found) && ((string) $found !== '') && ($found !== false)) ? (string) $found : null;
}

/**
 * The items of a check box group's or multiple pick list's cell, which the
 * export joins with ', '. An option whose value holds a comma stays one
 * item: the longest run of pieces that is an option's value is taken
 * first, and a piece of no option is an item of its own. The text typed
 * beside "Other" stays whole too (pg_cf_other_leading()). Pure.
 *
 * @param string   $cell
 * @param array    $options the field's option values
 * @param string[] $others  pg_cf_other_labels() of its "Other" option
 * @return array of trimmed strings
 */
function pg_submitted_form_import_split($cell, $options, $others = array())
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

        if (($take === 1) && $others) {
            $typed = pg_cf_other_leading($others, ltrim(implode(',', array_slice($parts, $start))), $options);
            $take = ($typed === null) ? 1 : substr_count($typed, ',') + 1;
        }

        $values[] = trim(implode(',', array_slice($parts, $start, $take)));
    }

    return $values;
}

/**
 * The option values a cell's items name: an item that is an option's value
 * stays, else the one option whose value or label it is, written just so,
 * then in another case, then without accents. For a check box that stands
 * alone a written yes is its tick and a no an empty box
 * (pg_opt_in_answer()): "no" was stored as an answer and showed as ticked.
 * An item that names no option, or two, stays as written. Pure.
 *
 * @param string[] $values
 * @param array    $field  type, kind, options and labels (option value => label)
 * @return string[]
 */
function pg_submitted_form_import_choices($values, $field)
{
    $labels = (array) ($field['labels'] ?? array());

    if (!$labels || in_array((string) ($field['kind'] ?? ''), array('reference', 'product', 'page'), true)) {
        return $values;
    }

    $known = array_map('trim', array_merge(array_map('strval', (array) ($field['options'] ?? array())), array_map('strval', array_keys($labels))));
    $ways = array(
        'strval',
        function ($text) {
            return mb_strtolower($text, 'UTF-8');
        },
        'pg_submitted_form_import_label_fold',
    );
    $out = array();

    foreach ($values as $value) {
        $text = pg_submitted_form_import_label_text($value, false);

        if ((trim($value) === '') || in_array(trim($value), $known, true)) {
            $out[] = $value;
            continue;
        }

        $found = array();

        foreach ($ways as $way) {
            foreach ($labels as $option => $label) {
                if (($text !== '') && in_array($way($text), array($way((string) $option), $way(pg_submitted_form_import_label_text($label))), true)) {
                    $found[] = (string) $option;
                }
            }

            if ($found) {
                break;
            }
        }

        if (!$found && (count($labels) === 1) && ((string) ($field['type'] ?? '') === 'check box')) {
            $answer = pg_opt_in_answer($value, true);
            $found = ($answer === null) ? array() : array($answer ? (string) key($labels) : '');
        }

        $out[] = (count($found) === 1) ? $found[0] : $value;
    }

    return array_values(array_unique($out));
}

/**
 * The first of a cell's values that is no option of its field, for the
 * import's list of problems; '' when there is none, or the field stores no
 * options. An answer of the field's "Other" is one. Pure.
 *
 * @param string[] $values what pg_submitted_form_import_values() read
 * @param array    $field  type, kind, options, labels, rules
 * @return string
 */
function pg_submitted_form_import_unlisted($values, $field)
{
    $labels = (array) ($field['labels'] ?? array());

    if (!$labels || in_array((string) ($field['kind'] ?? ''), array('reference', 'product', 'page'), true)) {
        return '';
    }

    $known = array_map('trim', array_merge(array_map('strval', (array) ($field['options'] ?? array())), array_map('strval', array_keys($labels))));

    foreach ($values as $value) {
        if ((trim($value) !== '') && !in_array(trim($value), $known, true) && (pg_cf_other_text($field, trim($value)) === null)) {
            return trim($value);
        }
    }

    return '';
}

/**
 * The next row of the import's file, false at its end. No length cap: with
 * fgetcsv()'s 100,000, an unquoted cell longer than that was cut, and the
 * rest of its line came in as a record of its own.
 *
 * A quote after a backslash is written in two ways: a spreadsheet and the
 * earlier export double it and mean nothing by the backslash, so "C:\" is a
 * whole cell; pg_sheet_import_csv_line() (the export, a restore file, a
 * converted workbook) writes it for fgetcsv()'s backslash escape and quotes
 * every cell. A row that holds one is read as the second when it is whole
 * so, with a cell for each heading, and else as the first.
 *
 * @param resource $handle    pg_csv_open()
 * @param string   $separator pg_csv_read_separator()
 * @param int      $width     how many headings the file has, 0 for the
 *                            heading row itself
 * @return array|false
 */
function pg_submitted_form_import_row($handle, $separator, $width = 0)
{
    $start = ftell($handle);
    $row = fgetcsv($handle, 0, $separator, '"', '\\');
    $end = ftell($handle);

    if (($row === false) || ($start === false) || ($end === false) || ($end <= $start)) {
        return $row;
    }

    fseek($handle, $start);
    $text = (string) fread($handle, $end - $start);

    // A memory or disk stream may give less than asked in one read.
    while ((strlen($text) < $end - $start) && (($more = (string) fread($handle, $end - $start - strlen($text))) !== '')) {
        $text .= $more;
    }

    $next = fgetc($handle);

    // The two ways differ only where a quote follows a backslash. Where every
    // cell is quoted, so is the first one of the next row.
    $escaped = (strpos($text, '\\"') === false)
        || ((($width === 0) || (count($row) === $width)) && in_array($next, array('"', "\r", "\n", false), true) && pg_submitted_form_import_whole($text, $separator, true));

    if (!$escaped) {
        $plain = pg_submitted_form_import_plain_text($handle, $start);

        if (($plain !== '') && pg_submitted_form_import_whole($plain, $separator, false)) {
            fseek($handle, $start);

            // No character of a file's text is NUL: plain CSV on every PHP,
            // as '' is taken from 7.4 on only.
            return fgetcsv($handle, 0, $separator, '"', "\0");
        }
    }

    fseek($handle, $end);

    return $row;
}

/**
 * The text of the row at $start when a backslash means nothing: the lines
 * up to the one that closes every quote. '' for a row that does not end
 * within 8 MB or closes no quote.
 *
 * @param resource $handle
 * @param int      $start
 * @return string
 */
function pg_submitted_form_import_plain_text($handle, $start)
{
    fseek($handle, $start);
    $text = '';
    $quotes = 0;

    while ((strlen($text) < 8388608) && (($line = fgets($handle)) !== false)) {
        $text .= $line;
        $quotes += substr_count($line, '"');

        if ($quotes % 2 === 0) {
            return $text;
        }
    }

    return '';
}

/**
 * Whether a row's text is well formed to its last character. Plain CSV: each
 * cell quoted whole, its quotes doubled, or without a quote at all. With the
 * backslash escape: every cell quoted as pg_sheet_import_csv_line() writes
 * it. Pure.
 *
 * @param string $text
 * @param string $separator
 * @param bool   $escape
 * @return bool
 */
function pg_submitted_form_import_whole($text, $separator, $escape)
{
    $mark = preg_quote($separator, '/');
    $cell = $escape
        ? '"(?:[^"\\\\]++|\\\\.|"")*+"\\\\?'
        : '(?:"(?:[^"]++|"")*+"|[^"' . $mark . '\r\n]*+)';

    return preg_match('/\A' . $cell . '(?:' . $mark . $cell . ')*+\r?\n?\z/s', $text) === 1;
}

/**
 * The field a column's heading fills, from the form's fields of that name
 * as the database compares it (no case, no diacritics); null for none. An
 * information block holds no answer, so no column fills it, as Add
 * Submitted Form writes none for it; nor does one fill a signature, which
 * is given by signing (the export's cell names the drawing's file). The heading is read trimmed: "name,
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
        if (!in_array((string) ($row['type'] ?? ''), array('information', 'signature'), true)) {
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
 * A field's label, or a heading written after it, as plain text: no HTML,
 * entities read, runs of spaces as one, a ":" or "*" at the end left out.
 * Pure.
 *
 * @param string $text
 * @param bool   $html whether it is a stored label; a heading holds no HTML
 * @return string
 */
function pg_submitted_form_import_label_text($text, $html = true)
{
    $text = (string) $text;

    if ($html) {
        $text = strip_tags((string) preg_replace('/<(?:br|\/p|\/div|\/li)\b[^>]*>/i', '$0 ', $text));
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    // Accents written as marks of their own are the same letters.
    if (class_exists('Normalizer')) {
        $text = Normalizer::normalize($text, Normalizer::FORM_C) ?: $text;
    }

    $text = (string) preg_replace('/[\s\x{A0}\x{3000}\x{FEFF}\x{200B}]+/u', ' ', $text);

    return trim((string) preg_replace('/[\s:*\x{FF1A}\x{FF0A}]+$/u', '', $text));
}

/**
 * A label's text as it is compared, without case and diacritics: İ, I, ı and
 * i are one letter, é is e, an Arabic vowel mark is left out. A mark that
 * makes another letter stays (が is not か, й is not и). Pure.
 *
 * @param string $text pg_submitted_form_import_label_text()
 * @return string
 */
function pg_submitted_form_import_label_fold($text)
{
    $intl = class_exists('Normalizer');

    if ($intl) {
        $text = Normalizer::normalize($text, Normalizer::FORM_KC) ?: $text;
    }

    // The table comes first: lower case makes two characters of İ.
    $text = str_replace('ς', 'σ', mb_strtolower(pg_transliterate_to_ascii($text), 'UTF-8'));

    if ($intl) {
        $text = Normalizer::normalize($text, Normalizer::FORM_D) ?: $text;
    }

    $text = (string) preg_replace('/[\p{Latin}\p{Greek}\p{Arabic}\p{Hebrew}]\K\p{Mn}+/u', '', $text);

    return $intl ? (string) (Normalizer::normalize($text, Normalizer::FORM_C) ?: $text) : $text;
}

/**
 * The fields a heading names by their label: those labelled just so, else
 * those whose label differs in case alone, else in diacritics too. A field
 * no column fills (pg_submitted_form_import_field()) is not among them.
 * Pure.
 *
 * @param array  $fields  form_fields rows: id, name, label, type, ...
 * @param string $heading
 * @return array none, the one field, or all that share the label
 */
function pg_submitted_form_import_by_label($fields, $heading)
{
    $ways = array(
        'strval',
        function ($text) {
            return mb_strtolower($text, 'UTF-8');
        },
        'pg_submitted_form_import_label_fold',
    );
    $heading = pg_submitted_form_import_label_text($heading, false);
    $labels = array();

    foreach ($fields as $index => $field) {
        if (pg_submitted_form_import_field(array($field), $field['name'])) {
            $labels[$index] = pg_submitted_form_import_label_text($field['label'] ?? '');
        }
    }

    foreach (($heading === '') ? array() : $ways as $way) {
        $found = array_intersect_key($fields, array_filter($labels, function ($label) use ($way, $heading) {
            return ($label !== '') && ($way($label) === $way($heading));
        }));

        if ($found) {
            return array_values($found);
        }
    }

    return array();
}

/**
 * Which column fills which field: by the field's name, and only a heading
 * that is no field's name by a label. One column fills a field, the first
 * one of its name before any of its label; a label two fields have fills
 * neither. Pure but for $is_rows.
 *
 * @param array    $named   column => 'heading', 'field' (the row it names or
 *                          null), 'known' (whether a field has that name)
 * @param array    $all     the form's fields: id, name, label, type, ...
 * @param callable $is_rows field => whether it is a rows field
 * @param bool     $labels  whether a heading may be a label
 * @return array 'fields' => column => field, and lists of headings:
 *               'labels' (read by the label, the field's name after it),
 *               'unknown', 'double' (with the names of the fields),
 *               'repeated', 'rows'
 */
function pg_submitted_form_import_columns($named, $all, $is_rows, $labels = true)
{
    $columns = array('fields' => array(), 'labels' => array(), 'unknown' => array(), 'double' => array(), 'repeated' => array(), 'rows' => array());
    // The fields a column of their name fills, wherever it stands.
    $by_name = array();
    $filled = array();

    foreach ($named as $column) {
        if ($column['field']) {
            $by_name[$column['field']['id']] = true;
        }
    }

    foreach ($named as $key => $column) {
        $heading = (string) $column['heading'];
        $field = $column['field'];
        $found = ($labels && !$field && !$column['known']) ? pg_submitted_form_import_by_label($all, $heading) : array();
        $shown = trim((string) preg_replace('/\s+/u', ' ', $heading));

        if (count($found) > 1) {
            $columns['double'][] = $shown . ' (' . implode(', ', array_column($found, 'name')) . ')';
            continue;
        }

        $label = (bool) $found;
        $field = $label ? $found[0] : $field;

        if (!$field) {
            $columns['unknown'][] = $heading;

        // Its codes would make the record take over another record's rows.
        } elseif ($is_rows($field)) {
            $columns['rows'][] = $heading;

        // A second column would add its value next to the first one's.
        } elseif (isset($filled[$field['id']]) || ($label && isset($by_name[$field['id']]))) {
            $columns['repeated'][] = $heading;

        } else {
            $filled[$field['id']] = true;
            $columns['fields'][$key] = $field;

            if ($label) {
                $columns['labels'][] = $shown . ' (' . $field['name'] . ')';
            }
        }
    }

    return $columns;
}

/**
 * Which column of the file fills which field of the form, by the headings,
 * and the headings that fill none. The import and the question about the
 * chosen file read it alike.
 *
 * @param int   $page_id    the custom form's page
 * @param array $columns    the heading row
 * @param array $rows_kinds pg_coll_field_kinds() of the form
 * @param bool  $labels     whether a heading may be a field's label; not
 *                          where it is a stored name
 * @return array 'fields' => list of id, name, type, wysiwyg, multiple,
 *               options, labels (option value => label), rules, kind and key
 *               (the column's index), 'labels', 'unknown',
 *               'double', 'repeated' and 'rows' => lists of headings
 *               (pg_submitted_form_import_columns()), 'status_key' => the
 *               export's status column or false
 */
function pg_submitted_form_import_map($page_id, $columns, $rows_kinds, $labels = true)
{
    // A file the export wrote starts with the record's own columns
    // (status, reference code…): they fill no field, even one of the same
    // name, and the status column says whether the record is complete. Its
    // other headings are names: one of a field renamed since is not read as
    // the label of another field.
    $fixed_columns = pg_submitted_form_import_fixed_columns($columns);
    $status_key = $fixed_columns ? array_search('status', pg_submitted_form_export_columns(), true) : false;
    $labels = $labels && !$fixed_columns;
    $named = array();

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

        $named[$key] = array(
            'heading' => $field_name,
            'field'   => pg_submitted_form_import_field($matches, $field_name),
            'known'   => (bool) $matches,
        );
    }

    $map = pg_submitted_form_import_columns($named, $labels ? pg_submitted_form_import_form_fields($page_id) : array(), function ($field) use ($rows_kinds) {
        return pg_coll_is_rows_field($field['id'], $rows_kinds);
    }, $labels);
    $map['status_key'] = $status_key;
    $fields = array();

    foreach ($map['fields'] as $key => $row) {
        $field_id = $row['id'];

        // A check box group's or multiple pick list's option values
        // keep an option holding a comma one item, one an earlier export
        // holds under a value it had too.
        $rules = pg_schema_has('form_fields', 'rules') ? (array) db_item("SELECT type, rules FROM form_fields WHERE id = '" . (int) $field_id . "'") : array();
        $options = (($row['type'] == 'check box') || ($row['type'] == 'pick list'))
            ? array_merge(pg_submitted_form_option_values($field_id), array_map('strval', array_keys(pg_cf_option_earlier($rules)))) : array();
        $option_labels = array();

        if (in_array($row['type'], array('check box', 'pick list', 'radio button'), true)) {
            foreach ((array) db_items("SELECT value, label FROM form_field_options WHERE form_field_id = '" . (int) $field_id . "' ORDER BY sort_order, id") as $option) {
                if (trim((string) $option['value']) !== '') {
                    $option_labels[(string) $option['value']] = (string) $option['label'];
                }
            }
        }

        $fields[] =
            array(
                'options' => $options,
                'labels' => $option_labels,
                'rules' => (string) ($rules['rules'] ?? ''),
                'kind' => (string) ($rows_kinds[(int) $field_id]['kind'] ?? ''),
                'id' => $field_id,
                'name' => $row['name'],
                'type' => $row['type'],
                'wysiwyg' => $row['wysiwyg'],
                'multiple' => $row['multiple'],
                'key' => $key
            );
    }

    $map['fields'] = $fields;

    return $map;
}

/**
 * The fields of a form as a heading is compared with their labels.
 *
 * @param int $page_id
 * @return array
 */
function pg_submitted_form_import_form_fields($page_id)
{
    return (array) db_items("SELECT id, name, label, type, wysiwyg, multiple FROM form_fields WHERE page_id = '" . (int) $page_id . "' ORDER BY sort_order, id");
}

/**
 * The headings that fill no field, a sentence for each reason. The screen
 * says them before the import, the preview of a correction and the import's
 * result say them alike.
 *
 * @param array $map lists of headings: 'unknown', 'double', 'repeated', 'rows'
 * @return array plain texts, not escaped
 */
function pg_submitted_form_import_notes($map)
{
    $notes = array();
    $text = function ($list) use ($map) {
        return pg_csv_headings_text($map[$list] ?? array());
    };

    foreach (array(
        'unknown'  => lang(array('string' => 'These columns name no field of the form and are left out: {var:1}', 'vars' => array($text('unknown')))),
        'double'   => lang(array('string' => 'These columns have the label of more than one field as their heading and are left out; use the name of the field: {var:1}', 'vars' => array($text('double')))),
        'repeated' => lang(array('string' => 'These columns name a field another column already fills and are left out: {var:1}', 'vars' => array($text('repeated')))),
        'rows'     => lang(array('string' => 'These columns fill a rows field and are left out, so no record takes over another record\'s rows: {var:1}', 'vars' => array($text('rows')))),
    ) as $list => $sentence) {
        if ($text($list) !== '') {
            $notes[] = $sentence;
        }
    }

    return $notes;
}

/**
 * Why a file with no usable heading is refused, and what a heading has to be.
 *
 * @param array $fields the form's fields, one of which is the example
 * @return string plain text, not escaped
 */
function pg_submitted_form_import_no_heading($fields)
{
    $example = null;

    foreach ($fields as $field) {
        $label = pg_submitted_form_import_label_text($field['label'] ?? '');

        if (($label !== '') && pg_submitted_form_import_field(array($field), $field['name']) && (count(pg_submitted_form_import_by_label($fields, $label)) === 1)) {
            $example = $example ?? array($field['name'], $label);

            // A label that is not the name in other letters shows the two apart.
            if (pg_submitted_form_import_label_fold($label) !== pg_submitted_form_import_label_fold($field['name'])) {
                $example = array($field['name'], $label);
                break;
            }
        }
    }

    return lang('No heading of the file fills a field of the form, so nothing can be imported. The first line must name the columns: a heading is the name of a field, or its label as the form shows it.')
        . (($example === null) ? '' : ' ' . lang(array('string' => 'For example: "{var:1}" or "{var:2}".', 'vars' => $example)));
}

/**
 * What the screen says about the chosen file before the import: how many
 * records it holds and which headings fill no field.
 *
 * @param array $tables 'name' (of a workbook's sheet, '' for a CSV file),
 *                      'records' and 'map' of each table
 * @param array $fields the form's fields
 * @return string HTML, '' for a file without a table
 */
function pg_submitted_form_import_columns_html($tables, $fields)
{
    $html = '';

    foreach ($tables as $table) {
        $map = $table['map'];
        $lines = $map['fields'] ? pg_submitted_form_import_notes($map) : array_merge(array(pg_submitted_form_import_no_heading($fields)), pg_submitted_form_import_notes($map));
        $calm = !$lines && ($table['records'] > 0);
        $number = pg_format_number($table['records'], 0);

        // Several sheets: the person picks one of them after the upload.
        if ((count($tables) > 1) && ($table['name'] !== '')) {
            $count = ($table['records'] > 0)
                ? lang(array('string' => 'The sheet "{var:1}" holds {var:2} record(s).', 'vars' => array($table['name'], $number)))
                : lang(array('string' => 'The sheet "{var:1}" has no line under its headings.', 'vars' => array($table['name'])));
        } else {
            $count = ($table['records'] > 0)
                ? lang(array('string' => 'The file holds {var:1} record(s).', 'vars' => array($number)))
                : lang('The file has no line under its headings.');
        }

        if ($calm) {
            $count .= ' ' . lang('Every heading fits the form.');
        }

        if ($map['labels']) {
            $lines[] = lang(array('string' => 'Read by the label of the field: {var:1}', 'vars' => array(implode(', ', $map['labels']))));
        }

        $html .= '<div class="alert ' . ($calm ? 'theme-primary' : 'theme-warning') . ' py-3 px-5 small my-3 text-break"><div><i class="bi ' . ($calm ? 'bi-check2-circle' : 'bi-exclamation-triangle') . ' me-1" aria-hidden="true"></i>' . h($count) . '</div>'
            . ($lines ? '<div>' . implode('</div><div>', array_map('h', $lines)) . '</div>' : '') . '</div>';
    }

    return $html;
}

/**
 * What reads a cell of a form's date column as the import stores it, by
 * column; a Time field has no order of day and month. Pure.
 *
 * @param array $types column index => type of the field it fills
 * @return array column index => reader (includes/fn/import_dates.php)
 */
function pg_submitted_form_import_date_readers($types)
{
    $readers = array();

    foreach ($types as $key => $type) {
        if (in_array($type, array('date', 'date and time'), true)) {
            $readers[$key] = function ($cell) use ($type) {
                return pg_submitted_form_import_value($cell, $type);
            };
        }
    }

    return $readers;
}

/**
 * Answers the screen's question about the posted file and form
 * (pg_import_dates_answer()): the date order's line and what the headings
 * fill. A form the user may not edit has no date column, and nothing is said
 * about its fields.
 *
 * @return void
 */
function pg_submitted_form_import_answer_dates()
{
    $page_id = is_string($_POST['custom_form_page_id'] ?? null) ? (int) $_POST['custom_form_page_id'] : 0;
    $folder = db_value("SELECT page.page_folder FROM page WHERE (page.page_id = '" . $page_id . "') AND " . pg_form_page_sql('page'));
    $open = $folder && pg_page_edit_access($page_id, (int) $folder);
    $map = function ($columns) use ($page_id) {
        static $maps = array();
        $key = serialize($columns);

        return $maps[$key] ?? ($maps[$key] = pg_submitted_form_import_map($page_id, $columns, pg_coll_field_kinds($page_id)));
    };

    pg_import_dates_answer(function ($columns) use ($open, $map) {
        return $open ? pg_submitted_form_import_date_readers(array_column($map($columns)['fields'], 'type', 'key')) : array();
    }, array('/'), 'pg_submitted_form_import_row', function ($tables) use ($open, $map, $page_id) {
        if (!$open) {
            return '';
        }

        foreach ($tables as $index => $table) {
            $tables[$index]['map'] = $map($table['headings']);
        }

        return pg_submitted_form_import_columns_html($tables, pg_submitted_form_import_form_fields($page_id));
    });
}
