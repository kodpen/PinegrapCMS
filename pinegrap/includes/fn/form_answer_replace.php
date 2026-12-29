<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A record's answer to one field with new rows in place of the old ones: the
 * new ones are written first and the old ones deleted after, so a refused
 * write leaves the answer the record had.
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
 * @param int     $form_id  the record; an answer of no record (0) is not one
 *                          to replace, as an order's own rows have none
 * @param int     $field_id
 * @param array[] $rows     form_data column => value, without the two ids,
 *                          all with the same columns
 * @return bool false when the database refused; the old answer is still there
 */
function pg_form_answer_replace($form_id, $field_id, $rows)
{
    $form_id = (int) $form_id;
    $field_id = (int) $field_id;

    if ($form_id < 1) {
        return false;
    }

    $here = "(form_id = '$form_id') AND (form_field_id = '$field_id')";
    $old = array_map('intval', array_column((array) db_items("SELECT id FROM form_data WHERE $here"), 'id'));

    if ($rows) {
        $values = array();

        foreach ($rows as $row) {
            array_push($values, (string) $form_id, (string) $field_id, ...array_values($row));
        }

        $columns = array_keys(reset($rows));
        $marks = '(?, ?' . str_repeat(', ?', count($columns)) . ')';

        if (!db_q("INSERT INTO form_data (form_id, form_field_id, " . implode(', ', $columns) . ") VALUES " . implode(', ', array_fill(0, count($rows), $marks)), $values)) {
            return false;
        }
    }

    if ($old && !db_q("DELETE FROM form_data WHERE id IN (" . implode(', ', $old) . ")")) {
        db_q("DELETE FROM form_data WHERE $here AND (id NOT IN (" . implode(', ', $old) . "))");

        return false;
    }

    return true;
}
