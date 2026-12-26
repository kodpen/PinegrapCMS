<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What finishes the row an import of a list was cut off in
 * (list_import_run.php), for Import Key Codes and Import Submitted Forms.
 * Neither's rows name themselves: a code may stand twice, and a submitted
 * form is like another. So a row notes what it is about to write before it
 * writes it, and is told by that note when it is done over.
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
 * A key code as two rows of a file are compared.
 *
 * @param string $code
 * @return string
 */
function pg_list_run_key_code($code)
{
    return mb_strtolower(trim((string) $code), 'UTF-8');
}

/**
 * The rows that have a key code; the column is not unique.
 *
 * @param string $code
 * @return array
 */
function pg_list_run_key_code_rows($code)
{
    return (array) db_items("SELECT id, offer_code, enabled, expiration_date, notes, single_use, report FROM key_codes WHERE code = '" . e($code) . "' ORDER BY id");
}

/**
 * Whether the row at hand is over: an earlier try had written its key code
 * and only what it counts may be missing. Counts it then.
 *
 * @param array $run
 * @param array $values  pg_key_code_import_row()'s values
 * @param int   $user_id who imports
 * @return bool
 */
function pg_list_run_key_code_written(array &$run, array $values, $user_id)
{
    if (pg_list_run_was($run, array('+', 'changed'))) {
        return true;
    }

    $change = pg_list_run_was($run, array('=', 'doing', 'change'));

    // Another row now than the one it was about to change: it was changed.
    // Written again, a code used meanwhile would be opened again.
    if ($change) {
        if (pg_list_run_same_rows($change[3], pg_list_run_key_code_rows($values['code']))) {
            return false;
        }

        pg_list_run_note($run, array('+', 'changed'));

        return true;
    }

    $made = pg_list_run_was($run, array('=', 'key_codes'));
    $id = $made ? (int) $made[2] : 0;

    // Cut off between the write and its note.
    if (!$made && pg_list_run_was($run, array('=', 'doing', 'add'))) {
        $id = (int) db_value(
            "SELECT id FROM key_codes
            WHERE (id > '" . pg_list_run_last($run, 'key_codes') . "') AND (code = '" . e($values['code']) . "')
                AND (offer_code = '" . e($values['offer_code'] ?? '') . "') AND (user = '" . (int) $user_id . "')
            ORDER BY id
            LIMIT 1");
    }

    if ($id === 0) {
        return false;
    }

    pg_list_run_key_code_added($run, $id, $values['code']);

    return true;
}

/**
 * Notes a key code the row at hand has added.
 *
 * @param array  $run
 * @param int    $id
 * @param string $code
 * @return void
 */
function pg_list_run_key_code_added(array &$run, $id, $code)
{
    pg_list_run_note($run, array('=', 'key_codes', (int) $id, pg_list_run_key_code($code)));
    pg_list_run_note($run, array('+', 'added'));
}

/**
 * Whether two reads of records hold the same values. Pure.
 *
 * @param array $first
 * @param array $second
 * @return bool
 */
function pg_list_run_same_rows(array $first, array $second)
{
    $texts = function ($row) {
        return array_map('strval', $row);
    };

    return array_map($texts, array_values($first)) === array_map($texts, array_values($second));
}

/**
 * The rows of a file of submitted forms that hold anything, by the line they
 * start on.
 *
 * @param resource $handle    past its headings
 * @param string   $separator
 * @param array    $columns   the headings
 * @return Generator line => cells
 */
function pg_list_run_form_rows($handle, $separator, array $columns)
{
    $line = 1 + pg_csv_row_lines($columns);

    while ($row = pg_submitted_form_import_row($handle, $separator, count($columns))) {
        $next = $line + pg_csv_row_lines($row);

        if (!pg_import_row_is_blank($row)) {
            yield $line => $row;
        }

        $line = $next;
    }

    fclose($handle);
}

/**
 * The fields the rest of a file fills: the ones its columns filled as the
 * import began. A field removed or renamed since is not filled by the rows
 * still to come, nor does a column that was left out begin to fill one.
 *
 * @param array $map    pg_submitted_form_import_map() of the form as it is now
 * @param array $before column => field id, as the import began
 * @param array $columns the headings
 * @return array 'fields', and 'lost', the headings that fill nothing any more
 */
function pg_list_run_form_fields(array $map, array $before, array $columns)
{
    $fields = array_values(array_filter($map['fields'], function ($field) use ($before) {
        return (int) ($before[$field['key']] ?? 0) === (int) $field['id'];
    }));

    return array('fields' => $fields, 'lost' => array_values(array_intersect_key($columns, array_diff_key($before, array_column($fields, 'id', 'key')))));
}

/**
 * The submitted form of the row at hand: the one an earlier try wrote, known
 * by the reference code it noted before, else a new one.
 *
 * @param array    $run
 * @param callable $add reference code => id of the submitted form it adds
 * @return int 0 when the earlier one was deleted while the import stood
 *             still: it is not made again
 */
function pg_list_run_form(array &$run, $add)
{
    $doing = pg_list_run_was($run, array('=', 'doing', 'form'));
    $code = $doing ? (string) $doing[3] : (string) generate_form_reference_code();
    $form_id = $doing ? (int) db_value("SELECT id FROM forms WHERE reference_code = '" . e($code) . "'") : 0;

    if (($form_id === 0) && pg_list_run_was($run, array('=', 'forms'))) {
        return 0;
    }

    if (!$doing) {
        pg_list_run_note($run, array('=', 'doing', 'form', $code));
    }

    if ($form_id === 0) {
        $form_id = (int) $add($code);
    }

    if (!pg_list_run_was($run, array('=', 'forms'))) {
        pg_record_revisions_forget($form_id);
    }

    pg_list_run_note($run, array('=', 'forms', $form_id, 1));

    return $form_id;
}

/**
 * How many answers of each field an earlier try of the row at hand stored.
 *
 * @param array $run
 * @param int   $form_id
 * @return array field id => answers
 */
function pg_list_run_form_answers(array $run, $form_id)
{
    return $run['was'] ? array_count_values(db_values("SELECT form_field_id FROM form_data WHERE form_id = '" . (int) $form_id . "'")) : array();
}
