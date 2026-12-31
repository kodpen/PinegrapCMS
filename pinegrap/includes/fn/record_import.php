<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Corrects the existing records of a custom form (submitted forms and
 * collection items) from a second file.
 *
 *     $preview = pg_record_import_preview($user, $page_id, $path, array('key' => 'reference_code'));
 *     pg_record_import_rows($user, $preview['token'], 'change', 0, 50);   // what would change
 *     do { $run = pg_record_import_write($user, $preview['token']); } while ($run['ok'] && !$run['done']);
 *
 * The preview writes no record: it keeps what it found in a plan file, and
 * the write runs that plan and nothing else, in parts, once. Before the
 * first record is written, a restore file of the records as they were is
 * made in the shape of the Submitted Forms export, so importing it here puts
 * them back. The files stand in data/record_imports, which the server never
 * serves, under a random token.
 *
 * Nothing here prints or reads the request: a screen gives the user, the
 * form, a CSV file (a workbook goes through pg_sheet_import_upload() first)
 * and the choices.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/field_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/submitted_form_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_import.php');

// How long a preview waits to be confirmed, and a restore file is kept.
define('PG_RECORD_IMPORT_PREVIEW_AGE', 86400);
define('PG_RECORD_IMPORT_KEEP', 7 * 86400);

// How many records are read with one query.
define('PG_RECORD_IMPORT_BATCH', 200);

define('PG_RECORD_IMPORT_LIVEFORM', 'record_import');

/**
 * The folder of the plans and restore files, '' when it cannot be written.
 *
 * @return string
 */
function pg_record_import_directory()
{
    $directory = PG_FUNCTIONS_DIR . '/data/record_imports';

    if (!is_dir($directory)) {
        @mkdir($directory, 0700, true);
    }

    if (!is_dir($directory) || !pg_dir_writable($directory)) {
        return '';
    }

    // A second lock, for a server that serves data/ after all.
    if (!is_file($directory . '/.htaccess')) {
        @file_put_contents($directory . '/.htaccess', "Require all denied\n");
    }

    return $directory;
}

/**
 * One file of a run: 'json' its state, 'plan' what the preview found (one
 * JSON line each), 'skipped' what the write left out, 'csv' the restore file.
 *
 * @param mixed  $token 32 hex characters, checked before it nears a path
 * @param string $part
 * @return string '' for a token of another shape
 */
function pg_record_import_path($token, $part)
{
    if (!is_string($token) || (preg_match('/^[a-f0-9]{32}$/D', $token) !== 1)) {
        return '';
    }

    return PG_FUNCTIONS_DIR . '/data/record_imports/' . $token . '.' . $part;
}

/**
 * @param mixed $token
 * @return array|null
 */
function pg_record_import_state_read($token)
{
    $path = pg_record_import_path($token, 'json');
    $state = (($path !== '') && is_file($path)) ? json_decode((string) @file_get_contents($path), true) : null;

    return (is_array($state) && isset($state['status'], $state['page_id'])) ? $state : null;
}

/**
 * @param string $token
 * @param array  $state
 * @return bool false when the disk did not take it; the old state stays
 */
function pg_record_import_state_write($token, $state)
{
    $json = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    return is_string($json) && pg_file_write_whole(pg_record_import_path($token, 'json'), $json);
}

/**
 * When records were last erased with a person's data
 * (includes/fn/record_import_erase.php), 0 for never.
 *
 * @return int
 */
function pg_record_import_erased_at()
{
    $path = PG_FUNCTIONS_DIR . '/data/record_imports/erased';

    return is_file($path) ? (int) @file_get_contents($path) : 0;
}

/**
 * Whether records were erased since a run's file was read. Its new lines may
 * be the erased person's, and hold no record's id to tell them by.
 *
 * @param array $state
 * @return bool
 */
function pg_record_import_outdated($state)
{
    return $state['created'] <= pg_record_import_erased_at();
}

/**
 * @return string
 */
function pg_record_import_outdated_text()
{
    return lang('Records were erased on this site since the preview was made, so it can no longer be confirmed. Upload the file again.');
}

/**
 * Adds one entry to a plan or a list of skipped records.
 *
 * @param resource $handle
 * @param array    $entry
 * @return bool
 */
function pg_record_import_line_write($handle, $entry)
{
    $json = json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    return is_string($json) && pg_stream_write_all($handle, $json . "\n");
}

/**
 * Whether a person may correct the records of a form in a folder: whoever
 * Edit Submitted Form lets save them as the forms' manager.
 *
 * @param array $user      validate_user()
 * @param int   $page_id    the form's page
 * @param int   $folder_id  the folder it is filed in
 * @return bool
 */
function pg_record_import_may($user, $page_id, $folder_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_edit.php');

    return pg_rec_edit_may($user, ((int) ($user['role'] ?? 3) <= 2) || pg_page_edit_access((int) $page_id, (int) $folder_id));
}

/**
 * The form whose records are corrected, or why it cannot be.
 *
 * @param array $user
 * @param int   $page_id
 * @param array $form    given back: page_id, folder_id, form_name
 * @return string '' or the refusal, plain text
 */
function pg_record_import_form_refusal($user, $page_id, &$form)
{
    $form = db_item(
        "SELECT page.page_id, page.page_folder AS folder_id, custom_form_pages.form_name
        FROM page
        LEFT JOIN custom_form_pages ON custom_form_pages.page_id = page.page_id
        WHERE (page.page_id = '" . (int) $page_id . "') AND " . pg_form_page_sql('page'));

    if (!$form) {
        return lang('The selected custom form could not be found. Please choose a different custom form.');
    }

    if (!pg_record_import_may($user, $form['page_id'], $form['folder_id'])) {
        return lang('You do not have access to import submitted forms for that custom form. Please choose a different custom form.');
    }

    return pg_submitted_form_add_refusal($form['folder_id'], pg_recycle_bin_folder_ids());
}

/**
 * A run of this module, for the person who asks: it must be of a form whose
 * records they may edit, and with $own their own.
 *
 * @param array $user
 * @param mixed $token
 * @param bool  $own
 * @return array|null
 */
function pg_record_import_open($user, $token, $own = true)
{
    $state = pg_record_import_state_read($token);

    if (($state === null) || ($own && ((int) $state['user_id'] !== (int) $user['id']))) {
        return null;
    }

    return (pg_record_import_form_refusal($user, $state['page_id'], $form) === '') ? $state : null;
}

/**
 * The form's fields by id, with their collection kind.
 *
 * @param int $page_id
 * @return array
 */
function pg_record_import_fields($page_id)
{
    $kinds = pg_coll_field_kinds((int) $page_id);
    $fields = array();

    foreach (db_items(
        "SELECT id, name, rss_field, label, type, wysiwyg, multiple, required, " . (pg_schema_has('form_fields', 'rules') ? 'rules' : "'' AS rules") . "
        FROM form_fields
        WHERE page_id = '" . (int) $page_id . "'
        ORDER BY sort_order, id") as $field
    ) {
        $field['kind'] = (string) ($kinds[(int) $field['id']]['kind'] ?? '');
        $field['reference_page_id'] = (int) ($kinds[(int) $field['id']]['reference_page_id'] ?? 0);
        $field['options'] = array();
        $fields[(int) $field['id']] = $field;
    }

    return $fields;
}

/**
 * Whether a field can name a record: one value of plain text, a number, a
 * date or a choice. Pure.
 *
 * @param array $field a pg_record_import_fields() row
 * @return bool
 */
function pg_record_import_key_ok($field)
{
    $type = (string) $field['type'];

    return !in_array($type, array('information', 'signature', 'file upload', 'check box', 'text area'), true)
        && !(($type === 'pick list') && !empty($field['multiple']))
        && !in_array($field['kind'], array('rows', 'image'), true);
}

/**
 * The fields by their label as plain text; the name follows where two have
 * the same label, and stands alone where there is none. Pure.
 *
 * @param array $fields id => pg_record_import_fields() row
 * @return array id => text, not escaped
 */
function pg_record_import_key_labels($fields)
{
    $labels = array_map(function ($field) {
        return pg_submitted_form_import_label_text($field['label']);
    }, $fields);
    $uses = array_count_values($labels);

    foreach ($labels as $id => $label) {
        $name = (string) $fields[$id]['name'];
        $labels[$id] = ($label === '') ? $name : ($label . (($uses[$label] > 1) ? ' (' . $name . ')' : ''));
    }

    return $labels;
}

/**
 * What a person may pick to name a record: 'reference_code' first, then the
 * fields that can, as key => label.
 *
 * @param int $page_id
 * @return array
 */
function pg_record_import_key_options($page_id)
{
    return array('reference_code' => lang('Reference Code')) + pg_record_import_key_labels(array_filter(pg_record_import_fields($page_id), 'pg_record_import_key_ok'));
}

/**
 * A value that names a record, as the file's and the stored one are
 * compared: without the spaces around it and its case, a date or a number in
 * its stored form. "012" stays other than "12". Pure but for the site's date
 * and number format.
 *
 * @param mixed      $text
 * @param array|null $field the field, null for the reference code
 * @return string
 */
function pg_record_import_key($text, $field = null)
{
    $text = (string) preg_replace('/^[\s\x{A0}\x{FEFF}]+|[\s\x{A0}\x{FEFF}]+$/u', '', pg_csv_formula_unguard((string) $text));

    if ($field !== null) {
        $read = pg_submitted_form_import_values($text, array('multiple' => 0) + $field);
        $text = ($read['problem'] === '') ? (string) $read['values'][0] : $text;

        if ($field['kind'] === 'number') {
            $text = pg_record_import_plain_number($text);
        }
    }

    if (class_exists('Normalizer')) {
        $text = (string) (Normalizer::normalize($text, Normalizer::FORM_C) ?: $text);
    }

    return mb_strtolower($text, 'UTF-8');
}

/**
 * A stored number without the zeros that change nothing: 12.50 and 12.5 are
 * one value, as a workbook writes the second for the first. Pure.
 *
 * @param string $number
 * @return string
 */
function pg_record_import_plain_number($number)
{
    if (preg_match('/^(-?)0*(\d+)(?:\.(\d*?)0*)?$/D', (string) $number, $parts) !== 1) {
        return (string) $number;
    }

    $plain = $parts[2] . ((($parts[3] ?? '') !== '') ? '.' . $parts[3] : '');

    return (($parts[1] !== '') && ($plain !== '0')) ? '-' . $plain : $plain;
}

/**
 * The column that holds the reference code: the export's own, else one whose
 * heading says so. Pure.
 *
 * @param array $columns the heading row
 * @return int|null
 */
function pg_record_import_code_column($columns)
{
    foreach (array_values((array) $columns) as $index => $heading) {
        if (mb_strtolower(trim((string) $heading), 'UTF-8') === 'reference_code') {
            return $index;
        }
    }

    return null;
}

/**
 * Which records a value of the key names: key => list of forms.id. One query
 * for the whole form, false when it failed.
 *
 * @param int        $page_id
 * @param array|null $field the key field, null for the reference code
 * @return array|false
 */
function pg_record_import_index($page_id, $field)
{
    $sql = ($field === null)
        ? "SELECT id, reference_code FROM forms WHERE page_id = '" . (int) $page_id . "'"
        : "SELECT forms.id, form_data.data
           FROM form_data
           INNER JOIN forms ON forms.id = form_data.form_id
           WHERE (form_data.form_field_id = '" . (int) $field['id'] . "') AND (forms.page_id = '" . (int) $page_id . "')";
    $result = db_q($sql);

    if (!$result) {
        return false;
    }

    $index = array();

    while ($row = mysqli_fetch_row($result)) {
        $key = pg_record_import_key($row[1], $field);

        if ($key !== '') {
            $index['=' . $key][(int) $row[0]] = (int) $row[0];
        }
    }

    return array_map('array_values', $index);
}

/**
 * The records as they are stored, with every answer in its order and a hash
 * that tells whether anything of one has changed.
 *
 * @param array $ids forms.id
 * @return array|false forms.id => row with 'values' (field id => list of
 *                     array(data, type, file id)) and 'hash'
 */
function pg_record_import_records($ids)
{
    $ids = array_filter(array_map('intval', (array) $ids));

    if (!$ids) {
        return array();
    }

    $in = implode(',', $ids);
    $rows = db_q(
        "SELECT forms.id, forms.page_id, forms.reference_code, forms.address_name, forms.complete, forms.quiz_score,
            forms.submitted_timestamp, forms.last_modified_timestamp, page.page_folder AS folder_id
        FROM forms
        LEFT JOIN page ON page.page_id = forms.page_id
        WHERE forms.id IN (" . $in . ")");
    $values = $rows ? db_q("SELECT form_id, form_field_id, data, type, file_id FROM form_data WHERE form_id IN (" . $in . ") ORDER BY id") : false;

    if (!$values) {
        return false;
    }

    $records = array();

    while ($row = mysqli_fetch_assoc($rows)) {
        $records[(int) $row['id']] = $row + array('values' => array());
    }

    while ($row = mysqli_fetch_assoc($values)) {
        if (isset($records[(int) $row['form_id']])) {
            $records[(int) $row['form_id']]['values'][(int) $row['form_field_id']][] = array((string) $row['data'], (string) $row['type'], (int) $row['file_id']);
        }
    }

    foreach ($records as $id => $record) {
        ksort($record['values']);
        $records[$id]['hash'] = sha1(serialize(array((int) $record['page_id'], (int) $record['complete'], $record['values'])));
    }

    return $records;
}

/**
 * What a cell means for a field that holds $stored. A cell that reads as the
 * export writes the stored answer changes nothing, whatever the answer is;
 * so does an empty one unless $empty is given. Pure but for lang() and $code_of.
 *
 * @param string $cell
 * @param array  $field  type, wysiwyg, multiple, kind, options, name, label
 * @param array  $stored the stored values, strings
 * @param bool   $empty  an empty cell empties the field
 * @param callable|null $code_of pg_submitted_form_import_values()
 * @return array 'state' => 'same' | 'new' | 'refused', 'values' => list, 'reason'
 */
function pg_record_import_cell($cell, $field, $stored, $empty, $code_of = null)
{
    $plain = function ($text) {
        return trim(str_replace(array("\r\n", "\r"), "\n", (string) $text));
    };
    $same = array('state' => 'same', 'values' => array(), 'reason' => '');
    $text = $plain(pg_csv_formula_unguard((string) $cell));
    $shown = $plain(implode(', ', $stored));

    // A date of zeros only is an empty cell: it clears the field only where
    // an empty one does.
    if (in_array((string) ($field['type'] ?? ''), array('date', 'date and time'), true) && ($text !== $shown) && pg_date_input_zero($text)) {
        $text = '';
    }

    // The export guards a formula with an apostrophe, but not a text that
    // begins with one itself: such a cell is compared as it stands too.
    if (($text === $shown) || ($plain($cell) === $shown) || (($text === '') && !$empty)) {
        return $same;
    }

    if ($text === '') {
        return array('state' => 'new', 'values' => array(''), 'reason' => '');
    }

    $read = pg_submitted_form_import_values($text, $field, $code_of);

    if ($read['problem'] === '') {
        $values = array_values(array_filter(array_map($plain, $read['values']), 'strlen'));

        return pg_record_import_holds($field, $stored, $values) ? $same : array('state' => 'new', 'values' => $values, 'reason' => '');
    }

    return array('state' => 'refused', 'values' => array(), 'reason' => pg_record_import_value_reason($field, $text, $read['problem']));
}

/**
 * Whether a field that holds $stored would hold the same once $values are
 * saved. Pure.
 *
 * @param array $field
 * @param array $stored the stored values, strings
 * @param array $values
 * @return bool
 */
function pg_record_import_holds($field, $stored, $values)
{
    if ($field['kind'] === 'number') {
        $stored = array_map('pg_record_import_plain_number', $stored);
        $values = array_map('pg_record_import_plain_number', $values);
    } elseif (($field['type'] === 'text area') && !empty($field['wysiwyg'])) {
        $values = array_map(function ($html) {
            return pg_submitted_form_rich_text_in($html, false);
        }, $values);
    }

    return pg_submitted_form_comparable_answer($field, $stored) === pg_submitted_form_comparable_answer($field, $values);
}

/**
 * @param array  $field
 * @param string $text
 * @param string $problem pg_submitted_form_import_values()
 * @return string
 */
function pg_record_import_value_reason($field, $text, $problem)
{
    $vars = array(pg_submitted_form_field_caption($field), mb_strimwidth($text, 0, 60, '…', 'UTF-8'));

    if ($problem === 'date') {
        return lang(array('string' => 'The {var:1} field cannot hold "{var:2}": it is not a date or time this site reads.', 'vars' => $vars));
    }

    // The field kind Duration (includes/fn/duration_field.php).
    if (($problem === 'duration') && function_exists('pg_duration_refusal') && function_exists('pg_duration_unit')) {
        return pg_duration_refusal($vars[0], pg_duration_unit($field['kind']));
    }

    return ($problem === 'number')
        ? lang(array('string' => 'The {var:1} field cannot hold "{var:2}": it is not a number.', 'vars' => $vars))
        : lang(array('string' => 'The {var:1} field cannot hold "{var:2}": it names nothing the field offers.', 'vars' => $vars));
}

/**
 * Holds new values to the checks of Edit Submitted Form: required fields of
 * a completed record, the options offered, dates, addresses, a Title whose
 * address another record has, a collection's kinds.
 *
 * @param array $form   page_id, pretty (whether records have addresses)
 * @param array $fields pg_record_import_fields()
 * @param array $record a pg_record_import_records() row; id 0 for a new one
 * @param array $new    field id => list of values
 * @param bool  $required whether an emptied required field is refused
 * @return array array(refusal as plain text or '', the liveform with the values)
 */
function pg_record_import_check($form, $fields, $record, $new, $required)
{
    require_once(PG_FUNCTIONS_DIR . '/liveform.class.php');

    unset($_SESSION['software']['liveforms'][PG_RECORD_IMPORT_LIVEFORM]);
    $liveform = new liveform(PG_RECORD_IMPORT_LIVEFORM);
    $value = function ($field, $values) {
        return (($field['type'] === 'check box') || !empty($field['multiple'])) ? $values : (string) ($values[0] ?? '');
    };

    // The address check reads the Title and slug as they will be.
    foreach ($fields as $id => $field) {
        if (isset($new[$id]) || ($field['rss_field'] === 'title') || ($field['kind'] === 'slug')) {
            $liveform->assign_field_value($id, $value($field, $new[$id] ?? array_column($record['values'][$id] ?? array(), 0)));
        }
    }

    // A question the form's own rules hide for these answers is not asked;
    // looked up only when an answer is emptied.
    $hidden = ($required && in_array(array(''), $new, true) && function_exists('pg_submitted_form_rule_hidden'))
        ? pg_submitted_form_rule_hidden($form['page_id'], (int) $record['id'], array_map(function ($values) {
            return (count($values) > 1) ? $values : (string) ($values[0] ?? '');
        }, $new))
        : array();

    foreach ($new as $id => $values) {
        $field = $fields[$id];

        if ($required && !empty($field['required']) && !isset($hidden[(string) $id])) {
            $liveform->validate_required_field($id, lang(array('string' => '{var:1} is required.', 'vars' => h(pg_submitted_form_field_caption($field)))));
        }

        if ($liveform->check_field_error($id)) {
            continue;
        }

        // Looked up one by one: the screen's list of choices ends at 500.
        if (in_array($field['kind'], array('reference', 'product', 'page'), true)) {
            foreach (array_filter(array_map('trim', explode(',', implode(',', $values))), 'strlen') as $code) {
                if (pg_submitted_form_import_choice_code($field, $code) === null) {
                    $liveform->mark_error($id, h(pg_record_import_value_reason($field, $code, 'choice')));
                    break;
                }
            }

            continue;
        }

        // What is typed beside the field's "Other" is an answer it takes.
        $others = array_filter($values, function ($answer) use ($field) {
            return pg_cf_other_text($field, $answer) !== null;
        });
        $error = $field['options']
            ? pg_cf_option_value_error($field, $value($field, $values), array_merge($field['options'], $others, array_column($record['values'][$id] ?? array(), 0)))
            : null;

        if ($error !== null) {
            $liveform->mark_error($id, $error);
            continue;
        }

        pg_submitted_form_check_field($liveform, array('number_read' => true) + $field, $form['page_id'], $form['pretty'], ((int) $record['id'] > 0) ? (string) $record['id'] : '');
    }

    foreach ($liveform->field_error_texts() as $text) {
        return array(($text !== '') ? $text : lang('Please check this field.'), $liveform);
    }

    return array('', $liveform);
}

/**
 * Reads a file against the records of a form and keeps what a write would
 * do; no record is touched.
 *
 * $options: 'key' => 'reference_code' or a form_fields.id
 * (pg_record_import_key_options()), 'empty_cells' => an empty cell empties
 * its field, 'add_new' => a line that names no record adds one, 'encoding' =>
 * the character set picked for the file. The write reads the plan made here,
 * so its texts are the previewed ones; 'set' of the state says what the file
 * was read as.
 *
 * A restore file of this module is known by its content: its records are put
 * back exactly as they were, empty answers too, whatever the options say.
 *
 * @param array  $user    validate_user()
 * @param int    $page_id the custom form's page
 * @param string $path    a CSV file
 * @param array  $options
 * @return array 'ok' => false and 'message', or 'ok' => true, 'token',
 *               'restore' (the file is a known restore file), 'counts'
 *               (change, new, same, left) and 'headings' (unknown, repeated,
 *               rows, files: columns that correct nothing; seconds: Time
 *               fields that do not keep the seconds the file has)
 */
function pg_record_import_preview($user, $page_id, $path, $options)
{
    $refusal = pg_record_import_form_refusal($user, $page_id, $form);

    if ($refusal !== '') {
        return array('ok' => false, 'message' => $refusal);
    }

    pg_record_import_sweep();

    $token = bin2hex(random_bytes(16));
    $plan = (pg_record_import_directory() !== '') ? @fopen(pg_record_import_path($token, 'plan'), 'xb') : false;

    if (!$plan) {
        return array('ok' => false, 'message' => lang('The preview could not be kept on the server. Nothing was changed.'));
    }

    $state = array(
        'status'  => 'preview',
        'page_id' => (int) $page_id,
        'user_id' => (int) $user['id'],
        'created' => time(),
        'add_new' => !empty($options['add_new']),
        'empty_cells' => !empty($options['empty_cells']),
        'key'     => (string) ($options['key'] ?? ''),
        'restore' => pg_record_import_known($page_id, $path),
        'file'    => (string) @hash_file('sha256', $path),
        'set'     => pg_csv_read_state(),
        'counts'  => array('change' => 0, 'new' => 0, 'same' => 0, 'left' => 0),
        'fields'  => array(),
        'offset'  => 0,
        'hashes'  => array(),
        'done'    => array('changed' => 0, 'added' => 0, 'skipped' => 0),
        'headings' => array('unknown' => array(), 'repeated' => array(), 'rows' => array(), 'double' => array(), 'files' => array(), 'seconds' => array()),
    );

    // Counts an entry of the plan and writes it.
    $add = function ($kind, $entry) use (&$state, $plan) {
        $state['counts'][$kind]++;

        if ($kind === 'change') {
            $state['fields'] += array_fill_keys(array_keys($entry['fields']), 1);
        }

        return ($kind === 'same') || pg_record_import_line_write($plan, array('kind' => $kind) + $entry);
    };

    pg_time_limit(600);

    $message = ($state['restore'] !== '')
        ? pg_record_import_read_restore($state, $add)
        : pg_record_import_read_file($form, $path, $options, $state, $add);

    unset($_SESSION['software']['liveforms'][PG_RECORD_IMPORT_LIVEFORM]);

    // The file gives a record another e-mail address: the preview says that
    // the account that sent the record goes on seeing it.
    $state['address'] = (bool) array_intersect_key($state['fields'], array_flip(array_map('intval',
        (array) db_values("SELECT id FROM form_fields WHERE (page_id = '" . (int) $page_id . "') AND (contact_field = 'email_address')"))));

    $kept = @fclose($plan);
    // The same file's correction that was cut off, '' for none: the preview
    // asks whether to go on with that one.
    $state['cut'] = pg_record_import_cut($user, $page_id, $state['file']);

    if (($message === '') && (!$kept || !pg_record_import_state_write($token, $state))) {
        $message = lang('The preview could not be kept on the server. Nothing was changed.');
    }

    if (($message === '') && pg_record_import_outdated($state)) {
        $message = pg_record_import_outdated_text();
    }

    if ($message !== '') {
        pg_record_import_delete($token);

        return array('ok' => false, 'message' => $message);
    }

    return array('ok' => true, 'token' => $token, 'restore' => ($state['restore'] !== ''), 'counts' => $state['counts'], 'headings' => $state['headings']);
}

/**
 * The preview of a person's own file.
 *
 * @param array    $form    pg_record_import_form_refusal()
 * @param string   $path
 * @param array    $options pg_record_import_preview()
 * @param array    $state   its headings and set are filled in
 * @param callable $add     (kind, entry) => whether the plan took it
 * @return string '' or why there is no preview
 */
function pg_record_import_read_file($form, $path, $options, &$state, $add)
{
    $page_id = (int) $form['page_id'];
    $form['pretty'] = check_if_pretty_urls_are_enabled($page_id);
    $fields = pg_record_import_fields($page_id);
    $by_code = ((string) ($options['key'] ?? '') === 'reference_code');
    $key_field = $by_code ? null : ($fields[(int) ($options['key'] ?? 0)] ?? null);

    if (!$by_code && (($key_field === null) || !pg_record_import_key_ok($key_field))) {
        return lang('Choose what names a record in the file.');
    }

    $handle = pg_csv_open($path, $open_error, (string) ($options['encoding'] ?? ''), $state['set']);

    if (!$handle) {
        return pg_csv_open_message($open_error, $state['set']);
    }

    $separator = pg_csv_read_separator($handle);
    $columns = pg_csv_row_read($handle, $separator) ?: array();
    $map = pg_submitted_form_import_map($page_id, $columns, pg_coll_field_kinds($page_id));
    $key_column = $by_code ? pg_record_import_code_column($columns) : null;
    $mapped = array();
    $named_by = array();

    foreach ($map['fields'] as $column) {
        $id = (int) $column['id'];

        if (!$by_code && ($id === (int) $key_field['id'])) {
            $key_column = $column['key'];
            $fields[$id]['options'] = $column['options'];
            $fields[$id]['labels'] = $column['labels'];
            $named_by = array($id => $column['key']);
        } elseif ($column['type'] === 'file upload') {
            $state['headings']['files'][] = $column['name'];
        } elseif ($column['key'] !== $key_column) {
            $fields[$id]['options'] = $column['options'];
            $fields[$id]['labels'] = $column['labels'];
            $mapped[$id] = $column['key'];
        }
    }

    foreach (array('unknown', 'double', 'repeated', 'rows') as $list) {
        $state['headings'][$list] = $map[$list];
    }

    // The column of the codes names no field and is used all the same.
    if ($by_code && ($key_column !== null)) {
        $state['headings']['unknown'] = array_values(array_udiff($map['unknown'], array('reference_code'), 'strcasecmp'));
    }

    if ($key_column === null) {
        fclose($handle);

        return lang(array('string' => 'The file has no column "{var:1}", which names the records.', 'vars' => array($by_code ? 'reference_code' : $key_field['name'])))
            . ($map['double'] ? ' ' . implode(' ', pg_submitted_form_import_notes(array('double' => $map['double']))) : '');
    }

    if (!$mapped) {
        fclose($handle);

        return implode(' ', array_merge(array(lang('The file has no column that can be corrected beside the one that names the records. A heading is the name of a field, or its label as the form shows it.')), pg_submitted_form_import_notes($state['headings'])));
    }

    // First pass: how often the file has each key, and where first.
    $start = ftell($handle);
    $first_line = 1 + pg_csv_row_lines($columns);
    $seen = array();
    $line = $first_line;

    while ($row = pg_csv_row_read($handle, $separator, count($columns))) {
        $key = '=' . pg_record_import_key($row[$key_column] ?? '', $key_field);
        $seen[$key] = isset($seen[$key]) ? array($seen[$key][0], $line) : array($line, 0);
        $line += pg_csv_row_lines($row);
    }

    $index = $seen ? pg_record_import_index($page_id, $key_field) : array();

    if ($index === false) {
        fclose($handle);

        return lang('The records could not be read. Nothing was changed.');
    }

    // The keys a spreadsheet would have shortened: 00123 saved as 123.
    $shortened = array();

    foreach (array_keys($index) as $key) {
        if (preg_match('/^=0+([1-9]\d*)$/D', $key, $digits) === 1) {
            $shortened['=' . $digits[1]] = substr($key, 1);
        }
    }

    fseek($handle, $start);
    $line = $first_line;
    $taken = array();
    // What an erasure marked on the workbook while its sheet was not chosen.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/import_erased_marks.php');
    $marks = pg_import_marks_of_workbook();
    $context = array('form' => $form, 'fields' => $fields, 'mapped' => $mapped, 'named_by' => $named_by, 'status_key' => $map['status_key'], 'empty' => !empty($options['empty_cells']), 'add_new' => $state['add_new']);

    do {
        $batch = array();

        while ((count($batch) < PG_RECORD_IMPORT_BATCH) && ($row = pg_csv_row_read($handle, $separator, count($columns)))) {
            $at = $line;
            $line += pg_csv_row_lines($row);

            if (pg_import_row_is_blank($row)) {
                continue;
            }

            $shown = trim(pg_csv_formula_unguard((string) ($row[$key_column] ?? '')));
            $key = '=' . pg_record_import_key($shown, $key_field);
            $ids = $index[$key] ?? array();
            $reason = '';

            if (pg_import_marked($marks, $row)) {
                $reason = pg_import_erased_reason();
                $shown = '';
                $ids = array();
            } elseif ($key === '=') {
                $reason = lang('The line does not say which record it is: the value is empty.');
            } elseif ($seen[$key][1] > 0) {
                $other = ($seen[$key][0] === $at) ? $seen[$key][1] : $seen[$key][0];
                $reason = lang(array('string' => 'The file has this value more than once, also on line {var:1}.', 'vars' => array($other)));
            } elseif ((count($ids) > 1) || ($ids && isset($taken[$ids[0]]))) {
                $reason = lang('More than one record has this value.');
            } elseif (!$ids && isset($shortened[$key])) {
                $reason = lang(array('string' => 'No record has this value, but one has {var:1}. A spreadsheet drops the zeros in front of a number.', 'vars' => array($shortened[$key])));
            }

            if ($ids) {
                $taken[$ids[0]] = true;
            }

            $batch[] = array('line' => $at, 'key' => mb_strimwidth($shown, 0, 100, '…', 'UTF-8'), 'id' => ($reason === '') ? (int) ($ids[0] ?? 0) : 0, 'reason' => $reason, 'row' => $row);

            foreach ($mapped as $id => $column) {
                if (($fields[$id]['type'] === 'time') && preg_match('/\d:\d{1,2}:(?!00?(?!\d))\d/', (string) ($row[$column] ?? ''))) {
                    $state['headings']['seconds'][$id] = $fields[$id]['name'];
                }
            }
        }

        $records = pg_record_import_records(array_column($batch, 'id'));

        if ($records === false) {
            fclose($handle);

            return lang('The records could not be read. Nothing was changed.');
        }

        foreach ($batch as $item) {
            list($kind, $entry) = pg_record_import_plan_line($context, $item, $records[$item['id']] ?? null);

            if (!$add($kind, array('line' => $item['line'], 'key' => $item['key']) + $entry)) {
                fclose($handle);

                return lang('The preview could not be kept on the server. Nothing was changed.');
            }
        }
    } while (count($batch) === PG_RECORD_IMPORT_BATCH);

    fclose($handle);
    $state['headings']['seconds'] = array_values($state['headings']['seconds']);

    return array_sum($state['counts']) ? '' : lang('The file has no line under its headings.');
}

/**
 * What one line of the file would do.
 *
 * A record that is there keeps the value that names it; a new one gets it
 * with its other answers.
 *
 * @param array      $context form, fields, mapped (field id => column),
 *                            named_by (the same of the field that names a
 *                            record, empty for the reference code),
 *                            status_key, empty, add_new
 * @param array      $item    row, reason ('' unless the line is left out already)
 * @param array|null $record  the record it names, null for none
 * @return array array('change' | 'new' | 'same' | 'left', entry of the plan)
 */
function pg_record_import_plan_line($context, $item, $record)
{
    if ($item['reason'] !== '') {
        return array('left', array('reason' => $item['reason']));
    }

    if (($record === null) && ($item['id'] > 0)) {
        return array('left', array('reason' => lang('Record not found.')));
    }

    if (($record === null) && !$context['add_new']) {
        return array('new', array());
    }

    $complete = 1;

    if (($record === null) && ($context['status_key'] !== false)) {
        $status = pg_submitted_form_import_complete($item['row'][$context['status_key']] ?? '');

        if ($status === null) {
            return array('left', array('reason' => lang(array('string' => 'The status "{var:1}" is not Complete or Incomplete.', 'vars' => array(mb_strimwidth(trim((string) $item['row'][$context['status_key']]), 0, 60, '…', 'UTF-8'))))));
        }

        $complete = (int) $status;
    }

    $new = array();

    foreach ((($record === null) ? $context['named_by'] : array()) + $context['mapped'] as $id => $column) {
        // A line cut short says nothing about the columns it does not reach.
        if (!isset($item['row'][$column])) {
            continue;
        }

        $stored = array_column($record['values'][$id] ?? array(), 0);
        $field = $context['fields'][$id];
        // A code that names nothing goes on as written: the check below
        // refuses it by name.
        $cell = pg_record_import_cell($item['row'][$column], $field, $stored, $context['empty'], function ($code) use ($field) {
            return pg_submitted_form_import_choice_code($field, $code) ?? $code;
        });

        if ($cell['state'] === 'refused') {
            return array('left', array('reason' => $cell['reason']));
        }

        if ($cell['state'] === 'new') {
            $new[$id] = $cell['values'];
        }
    }

    if (($record !== null) && !$new) {
        return array('same', array());
    }

    list($refusal) = pg_record_import_check($context['form'], $context['fields'], $record ?? array('id' => 0, 'values' => array()), $new, ($record !== null) && !empty($record['complete']));

    if ($refusal !== '') {
        return array('left', array('reason' => $refusal));
    }

    if ($record === null) {
        return array('new', array('values' => $new, 'complete' => $complete));
    }

    return array('change', pg_record_import_change($record, $new));
}

/**
 * A change as the plan keeps it: the record, its hash, and of each field the
 * rows it holds and the values it gets. Pure.
 *
 * @param array $record
 * @param array $new    field id => values, or rows for a restore
 * @return array
 */
function pg_record_import_change($record, $new)
{
    $changes = array();

    foreach ($new as $id => $values) {
        $changes[$id] = array('was' => $record['values'][$id] ?? array(), 'now' => $values);
    }

    return array('id' => (int) $record['id'], 'code' => (string) $record['reference_code'], 'hash' => $record['hash'], 'fields' => $changes);
}

/**
 * The run whose restore file $path is, by its content; '' for another file.
 *
 * @param int    $page_id
 * @param string $path
 * @return string the run's token
 */
function pg_record_import_known($page_id, $path)
{
    $hash = (string) @hash_file('sha256', $path);

    foreach (($hash !== '') ? pg_record_import_tokens() : array() as $token) {
        $state = pg_record_import_state_read($token);

        if ($state && ((int) $state['page_id'] === (int) $page_id) && in_array($hash, $state['hashes'], true)) {
            return $token;
        }
    }

    return '';
}

/**
 * The preview of a restore file: every record its run wrote gets back the
 * rows it held, read from the run's own plan, so an answer no cell can say
 * (an empty required field, a text from before its field was a date) comes
 * back too.
 *
 * @param array    $state 'restore' names the run
 * @param callable $add   (kind, entry) => whether the plan took it
 * @return string '' or why there is no preview
 */
function pg_record_import_read_restore($state, $add)
{
    $run = pg_record_import_state_read($state['restore']);
    $plan = @fopen(pg_record_import_path($state['restore'], 'plan'), 'rb');

    if ($run && !empty($run['erased'])) {
        return lang('The records this file would put back were erased, so there is nothing to put back.');
    }

    if (!$run || !$plan) {
        return lang('The records could not be read. Nothing was changed.');
    }

    $fields = pg_record_import_fields($state['page_id']);
    $skipped = pg_record_import_skipped_ids($state['restore']);

    do {
        $batch = array();

        // What the run has not reached was not changed by it; the record it
        // stands at may have been saved just before the request was cut.
        while ((count($batch) < PG_RECORD_IMPORT_BATCH) && (ftell($plan) <= $run['offset']) && (($text = fgets($plan)) !== false)) {
            $entry = json_decode($text, true);

            if (is_array($entry) && ($entry['kind'] === 'change') && !isset($skipped[$entry['id']])) {
                $batch[$entry['id']] = $entry;
            }
        }

        $records = pg_record_import_records(array_keys($batch));

        if ($records === false) {
            fclose($plan);

            return lang('The records could not be read. Nothing was changed.');
        }

        foreach ($batch as $id => $entry) {
            $record = $records[$id] ?? null;
            $about = array('line' => 0, 'key' => $entry['code']);

            if (($record === null) || ($record['reference_code'] !== $entry['code']) || ((int) $record['page_id'] !== (int) $state['page_id'])) {
                $kept = $add('left', $about + array('reason' => lang('Record not found.')));
            } else {
                $new = array();

                foreach (array_intersect_key($entry['fields'], $fields) as $field_id => $change) {
                    if ($change['was'] !== ($record['values'][$field_id] ?? array())) {
                        $new[$field_id] = $change['was'];
                    }
                }

                $kept = $new ? $add('change', $about + pg_record_import_change($record, $new)) : $add('same', $about);
            }

            if (!$kept) {
                fclose($plan);

                return lang('The preview could not be kept on the server. Nothing was changed.');
            }
        }
    } while (count($batch) === PG_RECORD_IMPORT_BATCH);

    fclose($plan);

    return '';
}

/**
 * Runs a confirmed preview, for $seconds at a time: called again until
 * 'done'. Only the person who made the preview runs it, and a run that is
 * done answers its result again and writes nothing.
 *
 * @param array  $user
 * @param string $token
 * @param int    $seconds
 * @param bool   $give_up ends the run where it stands
 * @return array 'ok' => false and 'message', or 'ok' => true, 'done',
 *               'position' and 'total' (records and new lines), 'changed',
 *               'added', 'skipped' and 'restore' (a restore file is kept)
 */
function pg_record_import_write($user, $token, $seconds = 20, $give_up = false)
{
    $fail = function ($message) {
        return array('ok' => false, 'message' => $message);
    };
    $lock = 'pg_record_import_' . (is_string($token) ? substr($token, 0, 32) : '');

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 0)") !== 1) {
        return $fail(lang('This import is being written at this moment.'));
    }

    // The browser may stop waiting; a part is finished all the same.
    pg_ignore_user_abort(true);
    pg_time_limit(max(120, (int) $seconds * 6));

    // Read under the lock: the call before may have finished meanwhile.
    $state = pg_record_import_open($user, $token);

    if (($state === null) || (($state['status'] === 'preview') && ((time() - $state['created']) > PG_RECORD_IMPORT_PREVIEW_AGE))) {
        $answer = $fail(lang('The preview has expired. Upload the file again.'));
    } elseif (($state['status'] === 'preview') && pg_record_import_outdated($state)) {
        $answer = $fail(pg_record_import_outdated_text());
    } elseif ($give_up && ($state['status'] !== 'writing')) {
        $answer = $fail(lang('This import is done or was given up, so there is nothing to continue.'));
    } else {
        $state['given_up'] = $give_up || !empty($state['given_up']);
        $answer = pg_record_import_write_part($user, $token, $state, microtime(true) + max(1, (int) $seconds));
    }

    unset($_SESSION['software']['liveforms'][PG_RECORD_IMPORT_LIVEFORM]);
    db("SELECT RELEASE_LOCK('" . e($lock) . "')");

    return $answer;
}

/**
 * Gives up a correction that was cut off: the lines that are done stay, and
 * the restore file is made again of them alone.
 *
 * @param array  $user
 * @param string $token
 * @return array as pg_record_import_write()
 */
function pg_record_import_give_up($user, $token)
{
    return pg_record_import_write($user, $token, 1, true);
}

/**
 * Whether a record holds what a line of the plan gives it.
 *
 * @param array $record  a pg_record_import_records() row
 * @param array $fields
 * @param array $entry   pg_record_import_change()
 * @param bool  $restore 'now' holds rows as they were stored
 * @return bool
 */
function pg_record_import_written($record, $fields, $entry, $restore)
{
    foreach (array_intersect_key($entry['fields'], $fields) as $field_id => $change) {
        $stored = $record['values'][$field_id] ?? array();

        if ($restore ? ($stored !== $change['now']) : !pg_record_import_holds($fields[$field_id], array_column($stored, 0), $change['now'])) {
            return false;
        }
    }

    return true;
}

/**
 * Whether a line of the plan was cut off in its write: its record is there,
 * or holds what the line gives it.
 *
 * @param array $state
 * @param array $fields
 * @param array $entry
 * @return bool
 */
function pg_record_import_begun($state, $fields, $entry)
{
    if ($entry['kind'] === 'new') {
        return (($state['adding'] ?? '') !== '') && (bool) db_value("SELECT id FROM forms WHERE reference_code = '" . e($state['adding']) . "'");
    }

    $record = ($entry['kind'] === 'change') ? (pg_record_import_records(array($entry['id']))[$entry['id']] ?? null) : null;

    return $record && pg_record_import_written($record, $fields, $entry, $state['restore'] !== '');
}

/**
 * The values that name a record now, for the lines the preview found new:
 * another correction may have added them since.
 *
 * @param array $state
 * @param array $fields
 * @return array as pg_record_import_index(); none for the reference code,
 *               which a new record never takes from the file
 */
function pg_record_import_added_keys($state, $fields)
{
    $field = $fields[(int) $state['key']] ?? null;

    return $field ? (pg_record_import_index($state['page_id'], $field) ?: array()) : array();
}

/**
 * pg_record_import_write() under the run's lock.
 *
 * @param array  $user
 * @param string $token
 * @param array  $state
 * @param float  $until microtime() to stop at
 * @return array
 */
function pg_record_import_write_part($user, $token, $state, $until)
{
    $failed = array('ok' => false, 'message' => lang('The server could not keep the state of the import, so it stopped. Free some disk space and continue.'));

    if ($state['status'] === 'preview') {
        if ($state['counts']['change'] > 0) {
            $hash = pg_record_import_restore_make($token, $state);

            if ($hash === '') {
                return array('ok' => false, 'message' => lang('The restore file could not be made, so nothing was changed.'));
            }

            $state['hashes'][] = $hash;
        }

        $state['status'] = 'writing';
        $state['confirmed'] = time();

        if (!pg_record_import_state_write($token, $state)) {
            return $failed;
        }
    }

    if ($state['status'] === 'writing') {
        $plan = @fopen(pg_record_import_path($token, 'plan'), 'rb');
        $skipped = @fopen(pg_record_import_path($token, 'skipped'), 'ab');

        if (!$plan || !$skipped || (fseek($plan, $state['offset']) !== 0)) {
            return $failed;
        }

        pg_record_import_form_refusal($user, $state['page_id'], $form);
        $form['pretty'] = check_if_pretty_urls_are_enabled($state['page_id']);
        $fields = pg_record_import_fields($state['page_id']);

        foreach ($fields as $id => $field) {
            if (in_array($field['type'], array('pick list', 'radio button', 'check box'), true)) {
                $map = pg_submitted_form_import_map($state['page_id'], array($field['name']), array(), false);
                $fields[$id]['options'] = $map['fields'][0]['options'] ?? array();
                $fields[$id]['labels'] = $map['fields'][0]['labels'] ?? array();
            }
        }

        // Who wrote the words of a list is not known.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_app_saves.php');
        pg_form_import_kept($state['page_id'], $token, $state['confirmed'] ?? time());

        // An erasure that begins waits for this part to end.
        $erased = pg_record_import_erased_at();
        $complete = false;
        $changed = array();

        while ((microtime(true) < $until) && (pg_record_import_erased_at() === $erased) && (($text = fgets($plan)) !== false)) {
            $entry = json_decode($text, true);

            // Given up, only a line that was cut off in its write is finished.
            if ($state['given_up'] && !pg_record_import_begun($state, $fields, $entry)) {
                break;
            }

            $before = $state['offset'];
            $state['offset'] = ftell($plan);
            $reason = null;

            if ($entry['kind'] === 'change') {
                $reason = pg_record_import_write_record($user, $form, $fields, $entry, $state['restore'] !== '');
                $state['done'][($reason === '') ? 'changed' : 'skipped']++;
            } elseif (($entry['kind'] === 'new') && $state['add_new']) {
                // The code is kept before the record is made: a request cut
                // in between finds it and never adds the line a second time.
                if (($state['adding'] ?? '') === '') {
                    $state['adding'] = (string) generate_form_reference_code();

                    if (!pg_record_import_state_write($token, array('offset' => $before) + $state)) {
                        return $failed;
                    }

                    $on_file = $on_file ?? pg_record_import_added_keys($state, $fields);
                    $found = isset($on_file['=' . pg_record_import_key($entry['key'], $fields[(int) $state['key']] ?? null)]);
                } else {
                    $found = false;
                }

                if (!empty($entry['erased'])) {
                    $reason = lang('Records were erased on this site since the preview was made, so this line was not added. Import it again.');
                } elseif ($found) {
                    $reason = lang('A record with this value was added after the preview was made.');
                } else {
                    $reason = pg_record_import_write_new($user, $form, $fields, $entry, $state['adding']);
                }

                $state['adding'] = '';
                $state['done'][($reason === '') ? 'added' : 'skipped']++;
            }

            if ($reason === null) {
                continue;
            }

            if ($reason === '') {
                if ($entry['kind'] === 'new') {
                    $complete = $complete || !empty($entry['complete']);
                } else {
                    $changed[] = (int) $entry['id'];
                }
            } else {
                $told = pg_record_import_line_write($skipped, array('kind' => 'skipped', 'line' => $entry['line'], 'key' => $entry['key'], 'id' => $entry['id'] ?? 0, 'code' => $entry['code'] ?? '', 'reason' => $reason));

                if (!$told) {
                    return $failed;
                }
            }

            if (!pg_record_import_state_write($token, $state)) {
                return $failed;
            }
        }

        $ended = $state['given_up'] || ($state['offset'] >= (int) @filesize(pg_record_import_path($token, 'plan')));
        fclose($plan);
        fclose($skipped);

        // The texts of the part's complete records go to the languages that
        // translate on save, all in one reading of the form.
        if ($complete || ($changed && db_value("SELECT id FROM forms WHERE id IN (" . implode(',', $changed) . ") AND complete = '1' LIMIT 1"))) {
            pg_tr_records_saved($state['page_id'], (int) $user['id']);
        }

        if ($ended) {
            $state['status'] = 'done';

            // A record that was skipped was not changed by this run, so its
            // restore file does not hold it: it would undo somebody else's change.
            if ((($state['done']['skipped'] > 0) || $state['given_up']) && $state['hashes']) {
                $hash = pg_record_import_restore_make($token, $state);

                if ($hash !== '') {
                    $state['hashes'][] = $hash;
                }
            }

            log_activity(lang(array('string' => '{var:1} submitted form(s) of {var:2} were corrected from a file, {var:3} were added', 'vars' => array($state['done']['changed'], (string) $form['form_name'], $state['done']['added']))), (string) ($user['username'] ?? ''));
        }

        if (!pg_record_import_state_write($token, $state)) {
            return $failed;
        }
    }

    return array('ok' => true) + pg_record_import_progress($state);
}

/**
 * Where a run stands. Pure.
 *
 * @param array $state
 * @return array done, position, total, changed, added, skipped, restore
 */
function pg_record_import_progress($state)
{
    return array(
        'done'     => ($state['status'] === 'done'),
        'position' => array_sum($state['done']),
        'total'    => $state['counts']['change'] + ($state['add_new'] ? $state['counts']['new'] : 0),
        'restore'  => ($state['hashes'] !== array()) && (($state['status'] !== 'done') || ($state['done']['changed'] > 0)),
    ) + $state['done'];
}

/**
 * Writes one change of the plan as a save of Edit Submitted Form does: its
 * rights and checks asked again, the answers, who changed it, the address,
 * the record's history (and with it its application entry), the log and the
 * translations. The status stays, so no e-mail is sent.
 *
 * @param array $user
 * @param array $form    page_id, form_name, pretty
 * @param array $fields
 * @param array $entry   pg_record_import_change()
 * @param bool  $restore 'now' holds rows as they were stored
 * @return string '' when written, else why not
 */
function pg_record_import_write_record($user, $form, $fields, $entry, $restore)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_edit.php');

    // The lock a save in the designer's Preview takes.
    $lock = pg_rec_edit_lock_name($entry['id']);

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 10)") !== 1) {
        return lang('Someone else is saving this item. Please try again.');
    }

    $reason = pg_record_import_write_locked($user, $form, $fields, $entry, $restore);
    db("SELECT RELEASE_LOCK('" . e($lock) . "')");

    return $reason;
}

/**
 * pg_record_import_write_record() under the record's lock.
 *
 * @param array $user
 * @param array $form
 * @param array $fields
 * @param array $entry
 * @param bool  $restore
 * @return string
 */
function pg_record_import_write_locked($user, $form, $fields, $entry, $restore)
{
    $id = (int) $entry['id'];
    $records = pg_record_import_records(array($id));

    if ($records === false) {
        return lang('The change could not be saved.');
    }

    $record = $records[$id] ?? null;

    if (($record === null) || ($record['reference_code'] !== $entry['code'])) {
        return lang('Record not found.');
    }

    if (!pg_record_import_may($user, $record['page_id'], $record['folder_id'])) {
        return lang('Access denied.');
    }

    // A request cut right after it saved the record left it with the new
    // values: it is saved again, which finishes it, and is not somebody
    // else's change.
    $changed = ($record['hash'] !== $entry['hash']) && !pg_record_import_written($record, $fields, $entry, $restore);

    if ($changed || array_diff_key($entry['fields'], $fields)) {
        return lang('The record was changed on the site after the preview, so it was left as it is.');
    }

    $new = array_map(function ($change) {
        return $change['now'];
    }, $entry['fields']);
    $liveform = null;

    if (!$restore) {
        list($refusal, $liveform) = pg_record_import_check($form, $fields, $record, $new, !empty($record['complete']));

        if ($refusal !== '') {
            return $refusal;
        }
    }

    $user_id = (int) $user['id'];
    $before = pg_record_revision_before($id);

    // A save cut short leaves the record as it was: the server rolls back
    // what a lost connection had begun.
    @mysqli_begin_transaction(db::$con);
    $written = true;

    foreach ($new as $field_id => $rows) {
        $field = $fields[$field_id];
        $written = $written && db_q("DELETE FROM form_data WHERE (form_id = ?) AND (form_id != '0') AND (form_field_id = ?)", array((string) $id, (string) $field_id));

        if (!$written) {
            break;
        }

        if ($liveform !== null) {
            pg_submitted_form_save_value($liveform, $id, $field);
            continue;
        }

        foreach ($rows as $row) {
            $written = $written && db_q("INSERT INTO form_data (form_id, form_field_id, data, name, type) VALUES (?, ?, ?, ?, ?)", array((string) $id, (string) $field_id, (string) $row[0], (string) $field['name'], (string) $row[1]));
        }
    }

    $written = $written && db_q("UPDATE forms SET last_modified_user_id = ?, last_modified_timestamp = UNIX_TIMESTAMP() WHERE id = ?", array((string) $user_id, (string) $id));

    if (!$written || !mysqli_commit(db::$con)) {
        mysqli_rollback(db::$con);

        return lang('The change could not be saved.');
    }

    if ($form['pretty']) {
        update_submitted_form_address_name($id);
    }

    // Whoever calls, the stored pages that show the record are drawn again.
    pg_page_cache_mark_dirty();
    pg_record_revision_after($id, $before, $restore ? 'restore' : 'edit', $user_id);
    log_activity(lang(array('string' => 'submitted form (form name: {var:1}, reference code: {var:2}) was modified', 'vars' => array((string) $form['form_name'], $record['reference_code']))), (string) ($user['username'] ?? ''));

    if (!empty($record['complete'])) {
        pg_tr_records_saved($record['page_id'], $user_id, false);
    }

    return '';
}

/**
 * Adds one new line of the plan as a record, by the add screen's own write;
 * as with Import Submitted Forms, a required field the file does not have is
 * not asked for and no e-mail is sent.
 *
 * @param array $user
 * @param array $form
 * @param array $fields
 * @param array $entry  values, complete
 * @param string $code  the reference code the run has kept for it
 * @return string '' when added, else why not
 */
function pg_record_import_write_new($user, $form, $fields, $entry, $code)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');

    if (!pg_record_import_may($user, $form['page_id'], $form['folder_id'])) {
        return lang('Access denied.');
    }

    if (array_diff_key($entry['values'], $fields)) {
        return lang('The form was changed after the preview.');
    }

    list($refusal, $liveform) = pg_record_import_check($form, $fields, array('id' => 0, 'values' => array()), $entry['values'], false);

    if ($refusal !== '') {
        return $refusal;
    }

    $created = pg_submitted_form_create($liveform, pg_submitted_form_fields($form['page_id']), $form['page_id'], !empty($entry['complete']), (int) $user['id'], true, $form['pretty'], array(), false, null, $code);

    if (!$created) {
        return lang('The change could not be saved.');
    }

    pg_page_cache_mark_dirty();

    log_activity(lang(array('string' => 'submitted form (form name: {var:1}, reference code: {var:2}) was created', 'vars' => array((string) $form['form_name'], $created['reference_code']))), (string) ($user['username'] ?? ''));

    if (!empty($entry['complete'])) {
        pg_tr_records_saved($form['page_id'], (int) $user['id'], false);
    }

    return '';
}

/**
 * The records a run left out, as id => true.
 *
 * @param string $token
 * @return array
 */
function pg_record_import_skipped_ids($token)
{
    $ids = array();
    $path = pg_record_import_path($token, 'skipped');

    foreach (is_file($path) ? (array) file($path) : array() as $text) {
        $entry = json_decode($text, true);
        $ids[(int) ($entry['id'] ?? 0)] = true;
    }

    unset($ids[0]);

    return $ids;
}

/**
 * One record of a restore file, as the export writes it: a changed field as
 * it was, the others as they are. Pure but for lang() and the site's times.
 *
 * @param string $form_name
 * @param array  $fields  the file's fields, id => row
 * @param array  $record  a pg_record_import_records() row
 * @param array  $changes field id => 'was', the rows before the run
 * @return string
 */
function pg_record_import_restore_line($form_name, $fields, $record, $changes)
{
    $values = array();

    foreach ($fields as $id => $field) {
        $values[(string) $id] = array_column($changes[$id]['was'] ?? ($record['values'][$id] ?? array()), 0);
    }

    $cells = array_merge(
        array($form_name, $record['reference_code'], !empty($record['complete']) ? lang('Complete') : lang('Incomplete'), $record['address_name'], '', '', '', '',
            pg_csv_export_time($record['submitted_timestamp']), pg_csv_export_time($record['last_modified_timestamp']), '', '', $record['quiz_score']),
        pg_submitted_form_export_row(array_values($fields), $values));

    return pg_csv_export_line($cells, array_keys($cells));
}

/**
 * Makes the restore file of a run: the changed records as they were before
 * it, in the export's shape, with a column for each field the run changes.
 * Only a whole file takes its place.
 *
 * @param string $token
 * @param array  $state
 * @return string the file's SHA-256, '' when it could not be made
 */
function pg_record_import_restore_make($token, $state)
{
    $fields = array_intersect_key(pg_record_import_fields($state['page_id']), $state['fields']);
    $form_name = (string) db_value("SELECT form_name FROM custom_form_pages WHERE page_id = '" . (int) $state['page_id'] . "'");
    $skipped = pg_record_import_skipped_ids($token);
    $path = pg_record_import_path($token, 'csv');
    $plan = @fopen(pg_record_import_path($token, 'plan'), 'rb');
    $file = $plan ? @fopen($path . '.new', 'wb') : false;

    if (!$file) {
        return '';
    }

    // quiz_score always stands there: without it a field of that name in the
    // first column would be read as the export's.
    $written = pg_stream_write_all($file, "\xEF\xBB\xBF" . pg_csv_export_line(array_merge(pg_submitted_form_export_columns(), array('quiz_score'), array_column($fields, 'name')), array()));
    $more = true;

    while ($written && $more) {
        $batch = array();

        while ((count($batch) < PG_RECORD_IMPORT_BATCH) && ($more = ((empty($state['given_up']) || (ftell($plan) < $state['offset'])) && (($text = fgets($plan)) !== false)))) {
            $entry = json_decode($text, true);

            if (($entry['kind'] === 'change') && !isset($skipped[$entry['id']])) {
                $batch[$entry['id']] = $entry;
            }
        }

        $records = pg_record_import_records(array_keys($batch));
        $written = ($records !== false);

        foreach ($written ? $batch : array() as $id => $entry) {
            // Deleted since: there is nothing to put back.
            if (isset($records[$id])) {
                $written = $written && pg_stream_write_all($file, pg_record_import_restore_line($form_name, $fields, $records[$id], $entry['fields']));
            }
        }
    }

    fclose($plan);
    $written = @fclose($file) && $written;
    $hash = $written ? (string) @hash_file('sha256', $path . '.new') : '';

    if (($hash === '') || !@rename($path . '.new', $path)) {
        @unlink($path . '.new');

        return '';
    }

    return $hash;
}

/**
 * The lines of a preview or a run, for a screen: kind 'change' (with
 * 'fields': label, old, new), 'new', 'left' or 'skipped' (with 'reason').
 * 'line' is the file's line, 0 for a restore file; 'key' what names the
 * record there; 'id' and 'code' the record. All texts are plain.
 *
 * @param array  $user
 * @param string $token
 * @param string $kind
 * @param int    $from
 * @param int    $limit
 * @return array
 */
function pg_record_import_rows($user, $token, $kind, $from = 0, $limit = 50)
{
    $state = pg_record_import_open($user, $token);
    $path = pg_record_import_path($token, ($kind === 'skipped') ? 'skipped' : 'plan');
    $handle = ($state && is_file($path)) ? @fopen($path, 'rb') : false;
    $fields = $handle ? pg_record_import_fields($state['page_id']) : array();
    $rows = array();
    $at = 0;

    while ($handle && (count($rows) < $limit) && (($text = fgets($handle)) !== false)) {
        // Told apart without reading the whole line: a change may be long.
        if ((strpos($text, '{"kind":"' . $kind . '"') !== 0) || ($at++ < $from)) {
            continue;
        }

        $entry = json_decode($text, true);
        $row = array_intersect_key($entry, array('line' => 1, 'key' => 1, 'id' => 1, 'code' => 1, 'reason' => 1));

        foreach (($kind === 'change') ? array_intersect_key($entry['fields'], $fields) : array() as $id => $change) {
            $now = ($state['restore'] !== '') ? array_column($change['now'], 0) : $change['now'];
            list($old, $new) = pg_record_revision_excerpts(pg_record_import_shown($fields[$id], array_column($change['was'], 0)), pg_record_import_shown($fields[$id], $now));
            $row['fields'][] = array('label' => pg_submitted_form_field_caption($fields[$id]), 'old' => $old, 'new' => $new);
        }

        $rows[] = $row;
    }

    if ($handle) {
        fclose($handle);
    }

    return $rows;
}

/**
 * A field's values as one text a person reads: dates and times in the site's
 * format, formatted text without its tags.
 *
 * @param array $field
 * @param array $values
 * @return string
 */
function pg_record_import_shown($field, $values)
{
    $rich = ($field['type'] === 'text area') && !empty($field['wysiwyg']);

    if (in_array($field['type'], array('date', 'date and time', 'time'), true)) {
        foreach ($values as $index => $value) {
            $values[$index] = (string) pg_submitted_form_shown_answer($field, $value);
        }
    }

    return pg_record_revision_value_text($values, array(), $rich, 0);
}

/**
 * The restore files kept for a form, newest first, for whoever may edit its
 * records.
 *
 * @param array $user
 * @param int   $page_id
 * @return array list of token, created, user_id, records, expires
 */
function pg_record_import_restores($user, $page_id)
{
    if (pg_record_import_form_refusal($user, $page_id, $form) !== '') {
        return array();
    }

    $list = array();

    foreach (pg_record_import_tokens() as $token) {
        $state = pg_record_import_state_read($token);

        if ($state && ((int) $state['page_id'] === (int) $page_id) && ($state['done']['changed'] > 0) && is_file(pg_record_import_path($token, 'plan'))) {
            $list[] = array('token' => $token, 'created' => (int) $state['confirmed'], 'user_id' => (int) $state['user_id'], 'records' => (int) $state['done']['changed'], 'expires' => (int) $state['confirmed'] + PG_RECORD_IMPORT_KEEP);
        }
    }

    usort($list, function ($a, $b) {
        return $b['created'] - $a['created'];
    });

    return $list;
}

/**
 * The restore file of a run, to download or to give to
 * pg_record_import_preview(); null for somebody who may not edit the form.
 *
 * @param array  $user
 * @param string $token
 * @return array|null path, name
 */
function pg_record_import_restore_file($user, $token)
{
    $state = pg_record_import_open($user, $token, false);
    $path = ($state && isset($state['confirmed'])) ? pg_record_import_path($token, 'csv') : '';

    if (($path === '') || (!is_file($path) && !pg_record_import_restore_again($token))) {
        return null;
    }

    return array('path' => $path, 'name' => 'forms-restore-' . date('Y-m-d-His', (int) $state['confirmed']) . '.csv');
}

/**
 * Makes the restore file of a confirmed run again from its plan: an erasure
 * removed the one that held an erased record.
 *
 * @param string $token
 * @return bool
 */
function pg_record_import_restore_again($token)
{
    $lock = 'pg_record_import_' . $token;

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 10)") !== 1) {
        return false;
    }

    $state = pg_record_import_state_read($token);
    $hash = ($state && empty($state['erased'])) ? pg_record_import_restore_make($token, $state) : '';

    // Known by its content only once the state names it.
    if ($hash !== '') {
        $state['hashes'][] = $hash;

        if (!pg_record_import_state_write($token, $state)) {
            pg_record_import_part_delete($token, 'csv');
            $hash = '';
        }
    }

    db("SELECT RELEASE_LOCK('" . e($lock) . "')");

    return $hash !== '';
}

/**
 * The runs kept now.
 *
 * @return array of tokens
 */
function pg_record_import_tokens()
{
    $tokens = array();
    $directory = PG_FUNCTIONS_DIR . '/data/record_imports';

    foreach (is_dir($directory) ? (array) scandir($directory) : array() as $name) {
        if (preg_match('/^([a-f0-9]{32})\./', (string) $name, $match) === 1) {
            $tokens[$match[1]] = $match[1];
        }
    }

    return array_values($tokens);
}

/**
 * Removes every file of a run.
 *
 * @param string $token
 * @return void
 */
function pg_record_import_delete($token)
{
    foreach (array('csv', 'csv.new', 'skipped', 'plan.new', 'plan', 'json') as $part) {
        pg_record_import_part_delete($token, $part);
    }
}

/**
 * @param string $token
 * @param string $part
 * @return void
 */
function pg_record_import_part_delete($token, $part)
{
    $path = pg_record_import_path($token, $part);

    if (($path !== '') && is_file($path)) {
        @unlink($path);
    }
}

/**
 * The person's own runs of a form's import that were confirmed and are not
 * finished: the page was closed in between, or a part failed.
 *
 * @param array $user
 * @return array list of token, page_id, position, total
 */
function pg_record_import_unfinished($user)
{
    $list = array();

    foreach (pg_record_import_tokens() as $token) {
        $state = pg_record_import_state_read($token);

        if ($state && ($state['status'] === 'writing') && pg_record_import_open($user, $token)) {
            $list[] = array('token' => $token, 'page_id' => (int) $state['page_id']) + pg_record_import_progress($state);
        }
    }

    return $list;
}

/**
 * A person's unfinished correction of a form with this very file.
 *
 * @param array  $user
 * @param int    $page_id
 * @param string $hash    the file's SHA-256
 * @return string its token, '' for none
 */
function pg_record_import_cut($user, $page_id, $hash)
{
    foreach (pg_record_import_unfinished($user) as $run) {
        if (($run['page_id'] === (int) $page_id) && ($hash !== '') && ((pg_record_import_state_read($run['token'])['file'] ?? '') === $hash)) {
            return $run['token'];
        }
    }

    return '';
}

/**
 * Removes the previews nobody confirmed within a day and the runs whose
 * restore file has been kept for a week. Called by each preview and by
 * job.php.
 *
 * @param int|null $now
 * @return int runs removed
 */
function pg_record_import_sweep($now = null)
{
    $now = ($now === null) ? time() : (int) $now;
    $removed = 0;

    foreach (pg_record_import_tokens() as $token) {
        $state = pg_record_import_state_read($token);

        if ($state) {
            $end = isset($state['confirmed']) ? $state['confirmed'] + PG_RECORD_IMPORT_KEEP : $state['created'] + PG_RECORD_IMPORT_PREVIEW_AGE;
        } else {
            // A preview cut short, or one being made at this moment.
            $end = (int) @filemtime(pg_record_import_path($token, 'plan')) + PG_RECORD_IMPORT_PREVIEW_AGE;
        }

        if ($end <= $now) {
            pg_record_import_delete($token);
            $removed++;
        }
    }

    return $removed;
}
