<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Replaces the list a record owns (a field's choices, an offer's conditions,
 * a view's filters) so that a refused write leaves the list it had: the new
 * rows are written first and the old ones go after. No transaction is opened,
 * as a caller may be inside one and a site's tables may still be MyISAM.
 *
 * Two saves of one list can run side by side, so a save takes away only what
 * was there before its own rows: each taking away all but its own would leave
 * the list empty.
 *
 * Loaded by the screen or the job that writes such a list. Table and column
 * names are the caller's own constants, never posted text.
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
 * Writes rows one by one into a table with an auto id `id`. When one is
 * refused, the ones written before it are taken back.
 *
 * @param string  $table
 * @param array[] $rows column => value, each row with the same columns
 * @return int[]|false the new ids in the order of $rows
 */
function pg_list_rows_insert($table, $rows)
{
    $ids = array();

    foreach ($rows as $row) {
        $written = db_q("INSERT INTO $table (" . implode(', ', array_keys($row)) . ")
            VALUES (" . implode(', ', array_fill(0, count($row), '?')) . ")", array_values($row));

        if (!$written) {
            pg_list_rows_refused();
            pg_list_rows_delete($table, $ids);

            return false;
        }

        $ids[] = (int) mysqli_insert_id(db::$con);
    }

    return $ids;
}

/**
 * Logs why the last statement was refused, before another one clears it.
 */
function pg_list_rows_refused()
{
    error_log('Pinegrap: query failed: ' . mysqli_error(db::$con));
}

/**
 * @param string $table
 * @param int[]  $ids
 * @return bool
 */
function pg_list_rows_delete($table, $ids)
{
    return !$ids || (bool) db_q("DELETE FROM $table WHERE id IN (" . implode(', ', array_map('intval', $ids)) . ")");
}

/**
 * Puts $rows in place of the rows that $key = $id has in a table with an
 * auto id `id`.
 *
 * @param string  $table
 * @param string  $key
 * @param int     $id
 * @param array[] $rows column => value, without $key
 * @return bool false when the database refused; the old rows are still there
 */
function pg_list_rows_replace($table, $key, $id, $rows)
{
    return pg_list_rows_replace_where($table, array($key => (int) $id), $rows);
}

/**
 * The same for the rows that several columns name together.
 *
 * @param string  $table
 * @param array   $where column => value
 * @param array[] $rows  column => value, without the columns of $where
 * @return bool false when the database refused; the old rows are still there
 */
function pg_list_rows_replace_where($table, $where, $rows)
{
    foreach ($rows as $index => $row) {
        $rows[$index] = $where + $row;
    }

    $ids = pg_list_rows_insert($table, $rows);

    if ($ids === false) {
        return false;
    }

    $gone = db_q("DELETE FROM $table WHERE (" . implode(' = ?) AND (', array_keys($where)) . " = ?)" . ($ids ? " AND (id < " . $ids[0] . ")" : ''), array_values($where));

    if (!$gone) {
        pg_list_rows_refused();
        pg_list_rows_delete($table, $ids);

        return false;
    }

    return true;
}

/**
 * Puts $values in place of the ones linked to $key = $id in a link table of
 * two ids, which has no row id: the missing ones are added in one statement,
 * then the others go, and so does the second row of a link that stands twice.
 *
 * @param string $table
 * @param string $key
 * @param int    $id
 * @param string $column
 * @param int[]  $values
 * @return bool false when the database refused; every old link is still there
 */
function pg_list_links_replace($table, $key, $id, $column, $values)
{
    $id = (int) $id;
    $values = array_values(array_unique(array_map('intval', $values)));
    $held = array_map('intval', (array) db_values("SELECT $column FROM $table WHERE $key = '$id'"));
    $missing = array_values(array_diff($values, $held));

    if ($missing) {
        $rows = array();

        foreach ($missing as $value) {
            $rows[] = "('$id', '$value')";
        }

        if (!db_q("INSERT INTO $table ($key, $column) VALUES " . implode(', ', $rows))) {
            pg_list_rows_refused();

            return false;
        }
    }

    $gone = array_unique(array_diff($held, $values));
    $deletes = $gone ? array("($column IN (" . implode(', ', $gone) . "))") : array();

    foreach (array_count_values(array_intersect($held, $values)) as $value => $times) {
        if ($times > 1) {
            $deletes[] = "($column = '$value') LIMIT " . ($times - 1);
        }
    }

    foreach ($deletes as $delete) {
        if (!db_q("DELETE FROM $table WHERE ($key = '$id') AND " . $delete)) {
            pg_list_rows_refused();

            return false;
        }
    }

    return true;
}

/**
 * Puts one row in place of the ones $where names in a table without a row id
 * that holds one of them at most: the stored one is changed, a second one
 * goes after it.
 *
 * @param string     $table
 * @param array      $where column => value
 * @param array|null $row   the other columns, column => value; null: no row
 * @return bool false when the database refused; the old row is still there
 */
function pg_list_row_replace($table, $where, $row)
{
    $here = " WHERE (" . implode(' = ?) AND (', array_keys($where)) . " = ?)";
    $values = array_values($where);

    if ($row === null) {
        return (bool) db_q("DELETE FROM $table" . $here, $values);
    }

    $held = db_q("SELECT COUNT(*) AS held FROM $table" . $here, $values);

    if (!$held) {
        return false;
    }

    $held = (int) mysqli_fetch_assoc($held)['held'];

    if ($held === 0) {
        $row = $where + $row;

        return (bool) db_q("INSERT INTO $table (" . implode(', ', array_keys($row)) . ")
            VALUES (" . implode(', ', array_fill(0, count($row), '?')) . ")", array_values($row));
    }

    if (!db_q("UPDATE $table SET " . implode(' = ?, ', array_keys($row)) . " = ?" . $here, array_merge(array_values($row), $values))) {
        return false;
    }

    return ($held === 1) || (bool) db_q("DELETE FROM $table" . $here . " LIMIT " . ($held - 1), $values);
}

/**
 * The statements that put $rows in place of the rows $key = $id has in a
 * table without a row id, whose rows are read in the order they were written:
 * the new ones in one statement, then as many of each old row as there were.
 * InnoDB finds the row written first before its equal, so the new one stays;
 * MyISAM may take the new one instead, which changes the order alone. Pure
 * but for the escaping.
 *
 * @param string  $table
 * @param string  $key
 * @param int     $id
 * @param array[] $rows column => value, without $key, all with the same columns
 * @param array[] $held the rows stored now, with the same columns
 * @return array  add  string[] to run first
 *                drop string[] to run once every one of `add` went through
 */
function pg_list_rows_statements($table, $key, $id, $rows, $held)
{
    $id = (int) $id;
    $values = array();
    $times = array();
    $drop = array();

    foreach ($rows as $row) {
        $values[] = "('" . $id . "', '" . implode("', '", array_map('e', $row)) . "')";
    }

    foreach ($held as $row) {
        $where = "$key = '" . $id . "'";

        foreach ($row as $column => $value) {
            $where .= " AND $column " . (($value === null) ? 'IS NULL' : "= '" . e($value) . "'");
        }

        $times[$where] = ($times[$where] ?? 0) + 1;
    }

    foreach ($times as $where => $count) {
        $drop[] = "DELETE FROM $table WHERE $where LIMIT " . $count;
    }

    return array(
        'add'  => $values ? array("INSERT INTO $table ($key, " . implode(', ', array_keys(reset($rows))) . ") VALUES " . implode(', ', $values)) : array(),
        'drop' => $drop,
    );
}

/**
 * Puts new choices in place of a form field's, each with the choices of
 * another pick list it shows (`target_options`, which name it by its id).
 *
 * @param int     $field_id
 * @param array[] $choices  `row` the columns of form_field_options without
 *                          form_field_id, `targets` a list of values
 * @param array   $owner    the columns that name the form in target_options
 * @return bool false when the database refused; the field has its old choices
 */
function pg_form_field_choices_replace($field_id, $choices, $owner)
{
    $field_id = (int) $field_id;
    $old = array_map('intval', (array) db_values("SELECT id FROM form_field_options WHERE form_field_id = '$field_id'"));
    $ids = array();
    $target_ids = array();
    $written = true;

    foreach ($choices as $choice) {
        $id = pg_list_rows_insert('form_field_options', array(array('form_field_id' => (string) $field_id) + $choice['row']));

        if (!$id) {
            $written = false;
            break;
        }

        $ids[] = $id[0];
        $targets = array();

        foreach ($choice['targets'] as $value) {
            $targets[] = $owner + array('trigger_form_field_id' => (string) $field_id, 'trigger_option_id' => (string) $id[0], 'value' => (string) $value);
        }

        $target_id = pg_list_rows_insert('target_options', $targets);

        if ($target_id === false) {
            $written = false;
            break;
        }

        $target_ids = array_merge($target_ids, $target_id);
    }

    if ($written) {
        $written = db_q("DELETE FROM form_field_options WHERE (form_field_id = '$field_id')" . ($ids ? " AND (id < " . $ids[0] . ")" : ''));

        if (!$written) {
            pg_list_rows_refused();
        }
    }

    if (!$written) {
        pg_list_rows_delete('target_options', $target_ids);
        pg_list_rows_delete('form_field_options', $ids);

        return false;
    }

    // What the old choices showed goes last: a row left here belongs to no
    // choice any more, so the new choices stand when it stays.
    $gone = db_q("DELETE FROM target_options
        WHERE ((trigger_form_field_id = '$field_id')" . ($ids ? " AND (trigger_option_id < " . $ids[0] . ")" : '') . ")"
        . ($old ? " OR (trigger_option_id IN (" . implode(', ', $old) . "))" : ''));

    if (!$gone) {
        pg_list_rows_refused();
    }

    return true;
}
