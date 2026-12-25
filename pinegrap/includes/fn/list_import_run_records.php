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
