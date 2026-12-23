<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the rows of workflow tables: adding, changing, deleting and
 * moving them, and reading them with their formula columns worked out.
 *
 * A row's cells are one JSON object by column id (ws_wtable_cells_encode()),
 * checked against the table's columns as they are when the row is written
 * (ws_wtable_row_cells_check()). A change names the revision of the row it
 * was made on and is written by one UPDATE … WHERE revision = ?, so a change
 * made meanwhile by somebody else is never overwritten: it is refused with
 * changed_meanwhile (409). The table's row_count moves with every add and
 * delete in the same statement that checks the 5000-row limit, so two adds
 * at once cannot pass it.
 *
 * Person and record-link cells are read in the rows' JSON by the privacy
 * export and erasure (pg_privacy_wtable_rows()): a cell naming a person is
 * handed over with their pack and emptied when they are erased. The records
 * a row's link cells point at are kept in ws_refs with every add, change and
 * delete (ws_ref_source_write()), so a record's screen finds the row.
 *
 * A formula column names other columns of its table by name (Price *
 * Quantity) and is worked out from the row's cells on every read, by
 * ws_calc_evaluate(); nothing of it is stored.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/* ---------------------------------------------------------------------------
   Pure
   --------------------------------------------------------------------------- */

/**
 * Column types whose cells may not be filled yet. None: the privacy export
 * and erasure read person and record-link cells in the rows' JSON
 * (pg_privacy_wtable_rows()). A later type that holds personal data the
 * privacy paths cannot read yet is listed here until they can.
 *
 * @return string[]
 */
function ws_wtable_row_closed_types()
{
    return array();
}

/**
 * A row's cells as given by the person, checked: ws_wtable_row_cells_check()
 * with a cell of a closed type (ws_wtable_row_closed_types()) refused
 * (not_writable_yet) unless it empties the cell.
 *
 * @param array $columns column id => column
 * @param mixed $cells
 * @return array ok, cells, errors (column id => code)
 */
function ws_wtable_row_cells_input($columns, $cells)
{
    if (is_array($cells)) {
        $closed = array();

        foreach ($cells as $id => $value) {
            $type = $columns[(string) $id]['type'] ?? '';

            if (in_array($type, ws_wtable_row_closed_types(), true) && ($value !== null) && ($value !== '')) {
                $closed[(string) $id] = 'not_writable_yet';
            }
        }

        if (!empty($closed)) {
            return array('ok' => false, 'cells' => array(), 'errors' => $closed);
        }
    }

    return ws_wtable_row_cells_check($columns, $cells);
}

/**
 * A stored cell as a formula reads it: a number, money in whole units (1250
 * minor units with two decimals is 12.5), a checkbox 1 or 0, a list how many
 * items it holds, an empty cell nought. Text, a date, a status, a person or
 * a link is a value error; a lookup or a rollup is a ref error.
 *
 * @param array $column
 * @param mixed $value
 * @return float|string the number, or the error code
 */
function ws_wtable_formula_operand($column, $value)
{
    // A formula is worked out from the row's own cells, before the linked
    // rows of its lookups and rollups are read.
    if (in_array((string) ($column['type'] ?? ''), array('lookup', 'rollup'), true)) {
        return 'ref';
    }

    if (($value === null) || ($value === '')) {
        return 0.0;
    }

    switch ((string) $column['type']) {
        case 'number':
            return is_numeric($value) ? (float) $value : 'value';

        case 'money':
            $decimals = isset($column['options']['decimals']) ? (int) $column['options']['decimals'] : 2;

            return is_numeric($value) ? ((float) $value / pow(10, $decimals)) : 'value';

        case 'checkbox':
            return $value ? 1.0 : 0.0;

        case 'list':
            return is_array($value) ? (float) count($value) : 1.0;
    }

    return 'value';
}

/**
 * The formula columns of one row worked out. A formula names the other
 * columns by name; one formula may use another, a loop between them is a
 * cycle error. A value is rounded to 10 decimals so that 0.1 + 0.2 reads 0.3.
 *
 * @param array $columns column id => column (ws_wtable_columns())
 * @param array $cells   column id => stored value
 * @param array $bound   column id => expression with names bound; worked
 *                       out here when not given (ws_wtable_formulas_bound())
 * @return array values (column id => float|null), errors (column id => code)
 */
function ws_wtable_formula_values($columns, $cells, $bound = null)
{
    $bound = is_array($bound) ? $bound : ws_wtable_formulas_bound($columns);
    $values = array();
    $errors = array();
    $state = array();

    $work = null;
    $work = function ($id) use (&$work, &$values, &$errors, &$state, $columns, $cells, $bound) {
        if (($state[$id] ?? '') === 'done') {
            return isset($errors[$id]) ? $errors[$id] : $values[$id];
        }

        if (($state[$id] ?? '') === 'busy') {
            return 'cycle';
        }

        $state[$id] = 'busy';

        $outcome = ws_calc_evaluate((string) $bound[$id], function ($token) use (&$work, $columns, $cells, $bound) {
            if ($token[0] !== 'var') {
                return 'ref';
            }

            $used = (string) $token[1];

            if (!isset($columns[$used])) {
                return 'ref';
            }

            if (isset($bound[$used])) {
                return $work($used);
            }

            return ws_wtable_formula_operand($columns[$used], $cells[$used] ?? null);
        });

        $state[$id] = 'done';

        if ($outcome['ok'] && is_finite((float) $outcome['value'])) {
            $values[$id] = round((float) $outcome['value'], 10);

            return $values[$id];
        }

        $values[$id] = null;
        $errors[$id] = $outcome['ok'] ? 'value' : (string) $outcome['error'];

        return $errors[$id];
    };

    foreach (array_keys($bound) as $id) {
        $work((string) $id);
    }

    return array('values' => $values, 'errors' => $errors);
}

/**
 * The expression of every formula column with the table's column names put
 * in place (ws_calc_bind(), a column's id as its slot). Done once for a read
 * of many rows.
 *
 * @param array $columns column id => column
 * @return array column id => bound expression
 */
function ws_wtable_formulas_bound($columns)
{
    $known = ws_wtable_formula_names($columns);
    $bound = array();

    foreach ($columns as $id => $column) {
        if ((string) $column['type'] === 'formula') {
            list($bound[(string) $id]) = ws_calc_bind((string) ($column['options']['expression'] ?? ''), $known);
        }
    }

    return $bound;
}

/**
 * The names a formula of the table may use, as ws_calc_bind() takes them:
 * every column by its name, its id as the slot. Of two columns of one name
 * the later one is meant.
 *
 * @param array $columns column id => column
 * @return array[] folded name => text, slot
 */
function ws_wtable_formula_names($columns)
{
    $known = array();

    foreach ($columns as $id => $column) {
        $known[ws_calc_fold((string) $column['name'])] = array('text' => (string) $column['name'], 'slot' => (int) $id);
    }

    return $known;
}

/**
 * What renaming a column does to the other formula columns of its table:
 * each one naming the column is written with the new name, as a spreadsheet
 * keeps its formulas (ws_calc_rename()), so that no formula turns into a
 * ref error. Refused when the new name would make a formula work out
 * something else: read another column where it read this one (another
 * column has the name), read this one where it read another or a figure
 * (name_changes_formula), or grow past the formula limit
 * (name_formula_too_long). The renamed column's own expression, if it is a
 * formula, is what the person gives.
 *
 * @param array  $columns   column id => column, with the names they have now
 * @param int    $column_id the column renamed
 * @param string $name      its new name, checked (ws_wtable_name_check())
 * @return array ok, error, expressions (column id => expression, those
 *               rewritten), formula_names (the names of the formula
 *               columns rewritten, or at fault when refused)
 */
function ws_wtable_formulas_renamed($columns, $column_id, $name)
{
    $id = (string) (int) $column_id;
    $name = (string) $name;
    $out = array('ok' => true, 'error' => '', 'expressions' => array(), 'formula_names' => array());

    if (!isset($columns[$id]) || ((string) $columns[$id]['name'] === $name)) {
        return $out;
    }

    $renamed = $columns;
    $renamed[$id]['name'] = $name;
    $before = ws_wtable_formula_names($columns);
    $after = ws_wtable_formula_names($renamed);
    $limit = ws_wtable_limits()['formula'];
    $faults = array('name_changes_formula' => array(), 'name_formula_too_long' => array());

    foreach ($columns as $other => $column) {
        if (((string) $other === $id) || ((string) $column['type'] !== 'formula')) {
            continue;
        }

        $rename = ws_calc_rename((string) ($column['options']['expression'] ?? ''), $before, $after, (int) $id, $name);

        if (!$rename['faithful']) {
            $faults['name_changes_formula'][] = (string) $column['name'];
        } elseif ($rename['changed'] && (ws_wtable_length($rename['expression']) > $limit)) {
            $faults['name_formula_too_long'][] = (string) $column['name'];
        } elseif ($rename['changed']) {
            $out['expressions'][(string) $other] = $rename['expression'];
            $out['formula_names'][] = (string) $column['name'];
        }
    }

    foreach ($faults as $error => $names) {
        if (!empty($names)) {
            return array('ok' => false, 'error' => $error, 'expressions' => array(), 'formula_names' => $names);
        }
    }

    return $out;
}

/**
 * A row as read: its stored cells of columns the table still has, the
 * formula values beside them, and the formula errors by column id.
 *
 * @param array      $record  the ws_wtable_rows row
 * @param array      $columns column id => column
 * @param array|null $bound   ws_wtable_formulas_bound()
 * @return array id, position, revision, cells, formula_errors, created_by, created_at, updated_by, updated_at,
 *               via_message_id (the canvas it was last written through, 0 for none)
 */
function ws_wtable_row_out($record, $columns, $bound = null)
{
    $cells = ws_wtable_cells_merge($columns, ws_wtable_cells_decode($record['cells'] ?? null), array());
    $formulas = ws_wtable_formula_values($columns, $cells, $bound);

    foreach ($formulas['values'] as $id => $value) {
        $cells[$id] = $value;
    }

    return array(
        'id' => (int) $record['id'],
        'number' => (int) ($record['number'] ?? 0),
        'position' => (int) $record['position'],
        'revision' => (int) $record['revision'],
        'cells' => $cells,
        'formula_errors' => $formulas['errors'],
        'created_by' => (int) $record['created_by'],
        'created_at' => (int) $record['created_at'],
        'updated_by' => (int) $record['updated_by'],
        'updated_at' => (int) $record['updated_at'],
        'via_message_id' => (int) ($record['via_message_id'] ?? 0),
    );
}

/**
 * A row as it is handed to other software: cells and formula errors as
 * objects by column id (an empty one stays an object), the times as
 * ISO-8601 UTC.
 *
 * @param array $row ws_wtable_row_out()
 * @return array
 */
function ws_wtable_row_present($row)
{
    return array(
        'id' => (int) $row['id'],
        'number' => (int) ($row['number'] ?? 0),
        'position' => (int) $row['position'],
        'revision' => (int) $row['revision'],
        'cells' => (object) $row['cells'],
        'formula_errors' => (object) $row['formula_errors'],
        'created_by' => (int) $row['created_by'],
        'created_at' => ws_flow_time($row['created_at']),
        'updated_by' => (int) $row['updated_by'],
        'updated_at' => ws_flow_time($row['updated_at']),
        'via_message_id' => (int) ($row['via_message_id'] ?? 0),
    );
}

/**
 * Moving a row from one position to another among $count rows (positions
 * 1..$count): where it lands, and the rows between that shift by one to
 * make room.
 *
 * @param int $from
 * @param int $to
 * @param int $count
 * @return array to, low, high, shift (+1 or -1; 0 when nothing moves)
 */
function ws_wtable_move_plan($from, $to, $count)
{
    $from = (int) $from;
    $to = max(1, min((int) $to, max(1, (int) $count)));

    if ($to < $from) {
        return array('to' => $to, 'low' => $to, 'high' => $from - 1, 'shift' => 1);
    }

    if ($to > $from) {
        return array('to' => $to, 'low' => $from + 1, 'high' => $to, 'shift' => -1);
    }

    return array('to' => $to, 'low' => 0, 'high' => 0, 'shift' => 0);
}

/**
 * The revision a change was made on, or 0 when none is given.
 *
 * @param mixed $input
 * @return int
 */
function ws_wtable_row_revision_given($input)
{
    $revision = is_array($input) ? ($input['revision'] ?? null) : null;

    return (ws_wtable_is_whole($revision) && ((int) $revision > 0)) ? (int) $revision : 0;
}

/* ---------------------------------------------------------------------------
   Reading
   --------------------------------------------------------------------------- */

/**
 * The columns of a table in order, by id, locked for the transaction open
 * (SELECT … FOR UPDATE): a column rename reads the formulas it rewrites
 * this way, so that no other change of them comes in between.
 *
 * @param int $table_id
 * @return array column id => column (ws_wtable_column_from_row())
 */
function ws_wtable_columns_locked($table_id)
{
    $columns = array();

    foreach ((array) db_items("SELECT * FROM ws_wtable_columns WHERE table_id = '" . (int) $table_id . "' ORDER BY position, id FOR UPDATE") as $row) {
        $columns[(string) $row['id']] = ws_wtable_column_from_row($row);
    }

    return $columns;
}

/**
 * One row of a table as stored, or null.
 *
 * @param int $table_id
 * @param int $row_id
 * @return array|null
 */
function ws_wtable_row($table_id, $row_id)
{
    if (!ws_wtables_ready() || ((int) $row_id <= 0)) {
        return null;
    }

    $row = db_item("SELECT * FROM ws_wtable_rows WHERE id = '" . (int) $row_id . "' AND table_id = '" . (int) $table_id . "'");

    return is_array($row) ? $row : null;
}

/**
 * The row a table lists with this number (its position, 1 for the first
 * row), as stored, or null. Two rows added at once may share a number
 * (MAX(position) + 1 read by both): the first of them is given.
 *
 * @param int $table_id
 * @param int $position
 * @return array|null
 */
function ws_wtable_row_at($table_id, $position)
{
    if (!ws_wtables_ready() || ((int) $position <= 0)) {
        return null;
    }

    $row = db_item("SELECT * FROM ws_wtable_rows WHERE table_id = '" . (int) $table_id . "' AND position = '" . (int) $position . "' ORDER BY id LIMIT 1");

    return is_array($row) ? $row : null;
}

/**
 * The row that holds this stable number in its table (1 for the first row
 * the table was given, never shifted by a delete), as stored, or null.
 *
 * @param int $table_id
 * @param int $number
 * @return array|null
 */
function ws_wtable_row_numbered($table_id, $number)
{
    if (!ws_wtable_numbers_ready() || ((int) $number <= 0)) {
        return null;
    }

    $row = db_item("SELECT * FROM ws_wtable_rows WHERE table_id = '" . (int) $table_id . "' AND number = '" . (int) $number . "' ORDER BY id LIMIT 1");

    return is_array($row) ? $row : null;
}

/**
 * Take the table's next stable row number: the counter goes up by one in
 * a single statement, so two rows added at once never get the same number,
 * and a number once given is never given again (a row that then fails to
 * be written leaves a gap). 0 before the numbers are there.
 *
 * @param int $table_id
 * @return int
 */
function ws_wtable_number_take($table_id)
{
    if (!ws_wtable_numbers_ready() || ((int) $table_id <= 0)) {
        return 0;
    }

    db("UPDATE ws_wtables SET next_number = LAST_INSERT_ID(next_number + 1) WHERE id = '" . (int) $table_id . "'");

    if ((int) mysqli_affected_rows(db::$con) !== 1) {
        return 0;
    }

    return (int) db_value("SELECT LAST_INSERT_ID()");
}

/**
 * The number a row is shown and found by: its stable number, or its place
 * before the numbers are there (a row binned before them restored without
 * one). Pure.
 *
 * @param array $row as stored or as read
 * @return int
 */
function ws_wtable_row_label($row)
{
    return ((int) ($row['number'] ?? 0) > 0) ? (int) $row['number'] : (int) ($row['position'] ?? 0);
}

/**
 * The number column of an INSERT into the rows or the bin, '' before the
 * numbers are there, so the statement fits the schema either way.
 *
 * @param int $number
 * @return string
 */
function ws_wtable_number_field($number)
{
    return ws_wtable_numbers_ready() ? ', number' : '';
}

/**
 * The number's value in that INSERT, '' before the numbers are there.
 *
 * @param int $number
 * @return string
 */
function ws_wtable_number_value($number)
{
    return ws_wtable_numbers_ready() ? ", '" . max(0, (int) $number) . "'" : '';
}

/**
 * Has the step that keeps the canvas a row was written through run
 * (ws_wtable_rows.via_message_id, 11.0.193)?
 *
 * @return bool
 */
function ws_wtable_via_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_schema_has('ws_wtable_rows', 'via_message_id');
    }

    return $ready;
}

/**
 * The canvas a write comes through (a live page's bridge), 0 for any other
 * write. Pure.
 *
 * @param mixed $input via_message_id
 * @return int
 */
function ws_wtable_row_via_given($input)
{
    $via = is_array($input) ? ($input['via_message_id'] ?? 0) : 0;

    return (ws_wtable_is_whole($via) && ((int) $via > 0)) ? (int) $via : 0;
}

/**
 * The via_message_id column of an INSERT of a row, '' before the step ran.
 *
 * @return string
 */
function ws_wtable_via_field()
{
    return ws_wtable_via_ready() ? ', via_message_id' : '';
}

/**
 * Its value in that INSERT, '' before the step ran.
 *
 * @param int $via
 * @return string
 */
function ws_wtable_via_value($via)
{
    return ws_wtable_via_ready() ? ", '" . max(0, (int) $via) . "'" : '';
}

/**
 * Has the step that keeps which flow added a row run
 * (ws_wtable_rows.added_by_flow and the bin's, 11.0.350)?
 *
 * @return bool
 */
function ws_wtable_flow_mark_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_schema_has('ws_wtable_rows', 'added_by_flow')
            && (!pg_schema_has('ws_wtable_row_bin') || pg_schema_has('ws_wtable_row_bin', 'added_by_flow'));
    }

    return $ready;
}

/**
 * The added_by_flow column of an INSERT of a row, '' before the step ran.
 *
 * @return string
 */
function ws_wtable_flow_mark_field()
{
    return ws_wtable_flow_mark_ready() ? ', added_by_flow' : '';
}

/**
 * Its value in that INSERT, '' before the step ran.
 *
 * @param int $flow_id the flow that added the row, 0 for any other write
 * @return string
 */
function ws_wtable_flow_mark_value($flow_id)
{
    return ws_wtable_flow_mark_ready() ? ", '" . max(0, (int) $flow_id) . "'" : '';
}

/**
 * The last row a table lists, as stored, or null for a table without rows.
 *
 * @param int $table_id
 * @return array|null
 */
function ws_wtable_row_last($table_id)
{
    if (!ws_wtables_ready() || ((int) $table_id <= 0)) {
        return null;
    }

    $row = db_item("SELECT * FROM ws_wtable_rows WHERE table_id = '" . (int) $table_id . "' ORDER BY position DESC, id DESC LIMIT 1");

    return is_array($row) ? $row : null;
}

/**
 * How many rows hold each text value in one column, as stored: a status
 * column's keys.
 *
 * @param int  $table_id
 * @param int  $column_id
 * @param bool $bin       the table's deleted rows instead of its rows
 * @return array value => rows
 */
function ws_wtable_column_held_counts($table_id, $column_id, $bin = false)
{
    if (!ws_wtables_ready() || ((int) $table_id <= 0) || ((int) $column_id <= 0) || ($bin && !ws_wtable_bin_ready())) {
        return array();
    }

    $held = array();

    foreach ((array) db_items("SELECT cells FROM " . ($bin ? 'ws_wtable_row_bin' : 'ws_wtable_rows') . " WHERE table_id = '" . (int) $table_id . "'") as $record) {
        $cells = ws_wtable_cells_decode($record['cells'] ?? null);
        $value = $cells[(string) (int) $column_id] ?? null;

        if (is_string($value) && ($value !== '')) {
            $held[$value] = ($held[$value] ?? 0) + 1;
        }
    }

    return $held;
}

/**
 * The distinct text values the rows of a table and its deleted rows hold in
 * one column, read before a status column's choices change so a new choice
 * never takes a key a row still holds, or would hold again once restored.
 *
 * @param int $table_id
 * @param int $column_id
 * @return string[]
 */
function ws_wtable_column_held_values($table_id, $column_id)
{
    $held = ws_wtable_column_held_counts($table_id, $column_id) + ws_wtable_column_held_counts($table_id, $column_id, true);

    return array_map('strval', array_keys($held));
}

/**
 * The choices a status column would lose while rows hold them: their
 * labels with how many rows do, in the column's order. Those rows would
 * show no choice, and their next save would drop it. Pure.
 *
 * @param array $was  the column's choices (key, label)
 * @param array $now  the choices it is given
 * @param array $held key => rows (ws_wtable_column_held_counts())
 * @return array[] label, rows
 */
function ws_wtable_choices_lost($was, $now, $held)
{
    $kept = array_map('strval', array_column((array) $now, 'key'));
    $lost = array();

    foreach ((array) $was as $choice) {
        $key = (string) ($choice['key'] ?? '');

        if (!in_array($key, $kept, true) && !empty($held[$key])) {
            $lost[] = array('label' => (string) ($choice['label'] ?? $key), 'rows' => (int) $held[$key]);
        }
    }

    return $lost;
}

/**
 * The choices of ws_wtable_choices_lost() in one line: "Finished (12),
 * Waiting (3)". Pure.
 *
 * @param array[] $lost
 * @return string
 */
function ws_wtable_choices_lost_text($lost)
{
    return implode(', ', array_map(function ($choice) {
        return (string) $choice['label'] . ' (' . (int) $choice['rows'] . ')';
    }, (array) $lost));
}

/**
 * The rows of a table in order, as read (ws_wtable_row_out()). The 5000-row
 * limit bounds the read.
 *
 * @param int        $table_id
 * @param array|null $columns ws_wtable_columns(), read when not given
 * @return array[]
 */
function ws_wtable_rows($table_id, $columns = null)
{
    if (!ws_wtables_ready() || ((int) $table_id <= 0)) {
        return array();
    }

    $columns = is_array($columns) ? $columns : ws_wtable_columns($table_id);
    $bound = ws_wtable_formulas_bound($columns);
    $rows = array();

    foreach ((array) db_items("SELECT * FROM ws_wtable_rows WHERE table_id = '" . (int) $table_id . "' ORDER BY position, id") as $record) {
        $rows[] = ws_wtable_row_out($record, $columns, $bound);
    }

    return $rows;
}

/**
 * Some rows of a table by their ids, in the table's order, as read; an id
 * the table does not have is left out.
 *
 * @param int   $table_id
 * @param array $columns ws_wtable_columns()
 * @param int[] $ids
 * @return array[]
 */
function ws_wtable_rows_by_id($table_id, $columns, $ids)
{
    $ids = array_filter(array_map('intval', (array) $ids));

    if (!ws_wtables_ready() || ((int) $table_id <= 0) || empty($ids)) {
        return array();
    }

    $bound = ws_wtable_formulas_bound($columns);
    $rows = array();

    foreach ((array) db_items("SELECT * FROM ws_wtable_rows WHERE id IN (" . implode(',', $ids) . ") AND table_id = '" . (int) $table_id . "' ORDER BY position, id") as $record) {
        $rows[] = ws_wtable_row_out($record, $columns, $bound);
    }

    return $rows;
}

/**
 * Where the rows after the last row of a page begin, as SQL: past its
 * position, or, given its id too, past it in (position, id) order. Two rows
 * added at the same moment can share a position; by position alone the
 * second of them would be skipped when the page ended on the first. Pure.
 *
 * @param int $after    the last row's position, 0 for the first page
 * @param int $after_id the last row's id, 0 when not known
 * @return string
 */
function ws_wtable_rows_after_sql($after, $after_id = 0)
{
    $after = max(0, (int) $after);
    $after_id = max(0, (int) $after_id);

    if (($after === 0) || ($after_id === 0)) {
        return "position > '" . $after . "'";
    }

    return "(position > '" . $after . "' OR (position = '" . $after . "' AND id > '" . $after_id . "'))";
}

/**
 * One page of a table's rows in order, as read: the rows after a position,
 * and the position the next page starts after (null on the last page) with
 * the id of that row (next_id), since two rows may share a position.
 *
 * @param int   $table_id
 * @param array $columns ws_wtable_columns()
 * @param int   $after    the position of the last row of the page before, 0 for the first
 * @param int   $limit    1-250
 * @param int   $after_id the id of that row, 0 when not known
 * @return array rows (ws_wtable_row_out()), next, next_id
 */
function ws_wtable_rows_page($table_id, $columns, $after, $limit, $after_id = 0)
{
    $limit = max(1, min(250, (int) $limit));

    if (!ws_wtables_ready() || ((int) $table_id <= 0)) {
        return array('rows' => array(), 'next' => null, 'next_id' => null);
    }

    $records = (array) db_items("SELECT * FROM ws_wtable_rows WHERE table_id = '" . (int) $table_id . "'
        AND " . ws_wtable_rows_after_sql($after, $after_id) . " ORDER BY position, id LIMIT " . ($limit + 1));
    $more = (count($records) > $limit);
    $bound = ws_wtable_formulas_bound($columns);
    $rows = array();

    foreach (array_slice($records, 0, $limit) as $record) {
        $rows[] = ws_wtable_row_out($record, $columns, $bound);
    }

    $last = ($more && !empty($rows)) ? $rows[count($rows) - 1] : null;

    return array('rows' => $rows, 'next' => $last ? (int) $last['position'] : null, 'next_id' => $last ? (int) $last['id'] : null);
}

/* ---------------------------------------------------------------------------
   Writing
   --------------------------------------------------------------------------- */

/**
 * The refusal of a row's cells, with each refused column's code.
 *
 * @param array $errors column id => code
 * @return array
 */
function ws_wtable_cells_refusal($errors)
{
    return ws_wtable_refusal('cells_invalid', 'cells') + array('errors' => $errors);
}

/**
 * Why the person cells among checked cells are refused, null when none is:
 * each names someone on the team (not_person), as the row form offers only
 * the team; a customer's account or an id no account has would show that
 * customer's name, or a bare #id, to everyone who reads the table. A person
 * the row already holds is not checked again, so a row whose person has
 * left the team keeps its other cells editable.
 *
 * @param array      $columns  column id => column
 * @param array      $cells    column id => checked value
 * @param array      $old      column id => value the row holds
 * @param int[]|null $team_ids the team's ids, null to read them (ws_team_ids())
 * @return array|null ws_wtable_cells_refusal()
 */
function ws_wtable_person_cells_refusal($columns, $cells, $old = array(), $team_ids = null)
{
    $given = array();

    foreach ((array) $cells as $column_id => $value) {
        if ((($columns[(string) $column_id]['type'] ?? '') !== 'person') || !is_int($value) || (($old[(string) $column_id] ?? null) === $value)) {
            continue;
        }

        $given[(string) $column_id] = $value;
    }

    if (empty($given)) {
        return null;
    }

    $team = array_map('intval', ($team_ids === null) ? ws_team_ids() : (array) $team_ids);
    $errors = array();

    foreach ($given as $column_id => $value) {
        if (!in_array($value, $team, true)) {
            $errors[$column_id] = 'not_person';
        }
    }

    return empty($errors) ? null : ws_wtable_cells_refusal($errors);
}

/**
 * Whether a row write starts one kind of event: flows (a flow's row box),
 * webhooks (the table's channel events), notifications (the channel's card
 * and the agents a tag names). A team write starts all of them; a write
 * from a site page only those its table's rules open
 * (pg_data_site_rules_read()['events'], all off at first). Pure.
 *
 * @param array|null $events null for all
 * @param string     $kind
 * @return bool
 */
function ws_wtable_row_events_on($events, $kind)
{
    return ($events === null) || in_array($kind, (array) $events, true);
}

/**
 * Mark a table changed by a row write, so that it comes first among its
 * owner's tables.
 *
 * @param int  $table_id
 * @param bool $card     draw its channel card again
 */
function ws_wtable_touch($table_id, $card = true)
{
    db("UPDATE ws_wtables SET updated_at = '" . time() . "' WHERE id = '" . (int) $table_id . "'");

    // Its card in the channel draws it again (wtable_card.php).
    if ($card && function_exists('ws_wtable_card_touch')) {
        ws_wtable_card_touch($table_id);
    }
}

/**
 * May the person add a row to a table, and are its cells right?
 *
 * @param array      $viewer
 * @param array|null $table ws_wtable()
 * @param mixed      $input cells (column id => value)
 * @return array ok, cells, error, field, status (errors on cells_invalid)
 */
function ws_wtable_row_create_check($viewer, $table, $input)
{
    if (!ws_wtable_may(ws_wtable_access($viewer, $table), 'write')) {
        return ws_wtable_refusal('not_found', '', 404);
    }

    return ws_wtable_row_create_cells_check($viewer, $table, $input);
}

/**
 * Are a new row's cells right, and does one more row fit? The checks of
 * ws_wtable_row_create_check() past its team access test, which a caller
 * with access of its own (a site page, includes/fn/data_site.php) asks.
 *
 * @param array $viewer id; member decides only which link targets it reaches
 * @param array $table  ws_wtable()
 * @param mixed $input  cells (column id => value)
 * @return array ok, cells, error, field, status (errors on cells_invalid)
 */
function ws_wtable_row_create_cells_check($viewer, $table, $input)
{
    $columns = ws_wtable_columns((int) $table['id']);
    $cells = ws_wtable_row_cells_input($columns, is_array($input) ? ($input['cells'] ?? array()) : null);

    if (!$cells['ok']) {
        return ws_wtable_cells_refusal($cells['errors']);
    }

    $key = ws_wtable_key_cells_refusal((int) $table['id'], $columns, ws_wtable_cells_merge($columns, array(), $cells['cells']));

    if ($key === null) {
        $key = ws_wtable_link_cells_refusal($viewer, $columns, $cells['cells']);
    }

    if ($key === null) {
        $key = ws_wtable_person_cells_refusal($columns, $cells['cells']);
    }

    if ($key !== null) {
        return $key;
    }

    if (!ws_wtable_limit_allows('rows', (int) $table['row_count'])) {
        return ws_wtable_refusal('too_many_rows', '', 409);
    }

    return array('ok' => true, 'cells' => $cells['cells'], 'error' => '', 'field' => '', 'status' => 200);
}

/**
 * Add a row at the end of a table. The row is counted first, by the same
 * statement that checks the limit, and the count given back when the row
 * cannot be written.
 *
 * @param array      $viewer
 * @param array|null $table
 * @param mixed      $input cells; via_message_id, the canvas a live page
 *                          writes through (page_bridge.php)
 * @param int        $flow_id the flow whose box adds the row (steps.php), 0
 *                          for any other write; never read from $input, which
 *                          an API caller fills
 * @return array ok, error, field, status, row_id, revision
 */
function ws_wtable_row_create($viewer, $table, $input, $flow_id = 0)
{
    // Checked and written under the table's key lock when it has a key, so
    // two writes at once cannot both find a key free.
    $table_id = is_array($table) ? (int) $table['id'] : 0;
    $taken = (($table_id > 0) && (ws_wtable_key_column(ws_wtable_columns($table_id)) !== null)) ? ws_wtable_key_lock($table_id) : false;

    try {
        return ws_wtable_row_create_write($viewer, $table, $input, $flow_id);
    } finally {
        ws_wtable_key_unlock($table_id, $taken);
    }
}

/**
 * The write of ws_wtable_row_create(), under its lock.
 *
 * @return array
 */
function ws_wtable_row_create_write($viewer, $table, $input, $flow_id = 0)
{
    $check = ws_wtable_row_create_check($viewer, $table, $input);

    if (!$check['ok']) {
        return $check + array('row_id' => 0, 'revision' => 0);
    }

    return ws_wtable_row_create_store($viewer, $table, $check['cells'], $input, null, $flow_id);
}

/**
 * Write a new row of checked cells (ws_wtable_row_create_cells_check()),
 * counted first by the statement that holds the row ceiling. The caller
 * holds the key lock. The events a team write starts are all on; a site
 * write names the ones its table's rules open (ws_wtable_row_events_on()).
 *
 * @param array      $viewer  id: the row's author
 * @param array      $table
 * @param array      $checked column id => checked value
 * @param mixed      $input   via_message_id
 * @param array|null $events  null for all, else flows, webhooks, notifications
 * @param int        $flow_id the flow that adds the row, 0 for none
 * @return array ok, error, field, status, row_id, revision
 */
function ws_wtable_row_create_store($viewer, $table, $checked, $input, $events = null, $flow_id = 0)
{
    $table_id = (int) $table['id'];
    $now = time();

    db("UPDATE ws_wtables SET row_count = row_count + 1, updated_at = '" . $now . "'
        WHERE id = '" . $table_id . "' AND row_count < '" . (int) ws_wtable_limits()['rows'] . "'");

    if ((int) mysqli_affected_rows(db::$con) !== 1) {
        return ws_wtable_refusal('too_many_rows', '', 409) + array('row_id' => 0, 'revision' => 0);
    }

    $columns = ws_wtable_columns($table_id);
    $cells = ws_wtable_cells_merge($columns, array(), $checked);
    $position = (int) db_value("SELECT COALESCE(MAX(position), 0) FROM ws_wtable_rows WHERE table_id = '" . $table_id . "'") + 1;
    $number = ws_wtable_number_take($table_id);

    db("INSERT INTO ws_wtable_rows (table_id, position, cells, revision, created_by, created_at, updated_by, updated_at" . ws_wtable_number_field($number) . ws_wtable_flow_mark_field() . ws_wtable_via_field() . ")
        VALUES ('" . $table_id . "', '" . $position . "', '" . e(ws_wtable_cells_encode($cells)) . "', 1,
            '" . (int) $viewer['id'] . "', '" . $now . "', '" . (int) $viewer['id'] . "', '" . $now . "'" . ws_wtable_number_value($number)
            . ws_wtable_flow_mark_value($flow_id) . ws_wtable_via_value(ws_wtable_row_via_given($input)) . ")");

    $row_id = (int) mysqli_insert_id(db::$con);

    if ($row_id <= 0) {
        db("UPDATE ws_wtables SET row_count = IF(row_count > 0, row_count - 1, 0) WHERE id = '" . $table_id . "'");

        return ws_wtable_refusal('not_saved', '', 500) + array('row_id' => 0, 'revision' => 0);
    }

    ws_ref_source_write('wtable_row', array($row_id => ws_wtable_row_ref_tokens($columns, $cells)));
    // Its card in the channel draws it again (wtable_card.php).
    if (function_exists('ws_wtable_card_touch') && ws_wtable_row_events_on($events, 'notifications')) {
        ws_wtable_card_touch($table_id);
    }

    ws_wtable_row_announce('created', $table, $row_id, (int) $viewer['id'], array(), $events);

    if (ws_wtable_row_events_on($events, 'notifications')) {
        ws_wtable_row_ask_tags($viewer, $table, $row_id, array(), $cells, ws_wtable_row_via_given($input));
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'status' => 201, 'row_id' => $row_id, 'revision' => 1);
}

/**
 * May the person change a row, made on the revision they name, and are the
 * cells right? A row changed since is refused (changed_meanwhile, 409, with
 * the row's revision now).
 *
 * @param array      $viewer
 * @param array|null $table
 * @param array|null $row   ws_wtable_row()
 * @param mixed      $input cells, revision
 * @return array ok, cells, error, field, status
 */
function ws_wtable_row_update_check($viewer, $table, $row, $input)
{
    if (!ws_wtable_may(ws_wtable_access($viewer, $table), 'write')) {
        return ws_wtable_refusal('not_found', '', 404);
    }

    return ws_wtable_row_update_cells_check($viewer, $table, $row, $input);
}

/**
 * Is a change made on the row's revision, and are its cells right? The
 * checks of ws_wtable_row_update_check() past its team access test.
 *
 * @param array      $viewer
 * @param array      $table
 * @param array|null $row   ws_wtable_row()
 * @param mixed      $input cells, revision
 * @return array ok, cells, error, field, status
 */
function ws_wtable_row_update_cells_check($viewer, $table, $row, $input)
{
    if (!is_array($row)) {
        return ws_wtable_refusal('not_found', '', 404);
    }

    $revision = ws_wtable_row_revision_given($input);

    if ($revision === 0) {
        return ws_wtable_refusal('revision_missing', 'revision');
    }

    if ($revision !== (int) $row['revision']) {
        return ws_wtable_refusal('changed_meanwhile', 'revision', 409) + array('revision' => (int) $row['revision']);
    }

    if (empty($input['cells'])) {
        return ws_wtable_refusal('nothing_to_change', 'cells');
    }

    $columns = ws_wtable_columns((int) $table['id']);
    $cells = ws_wtable_row_cells_input($columns, $input['cells']);

    if (!$cells['ok']) {
        return ws_wtable_cells_refusal($cells['errors']);
    }

    $key = ws_wtable_key_cells_refusal((int) $table['id'], $columns,
        ws_wtable_cells_merge($columns, ws_wtable_cells_decode($row['cells'] ?? null), $cells['cells']), (int) $row['id'], ws_wtable_cells_decode($row['cells'] ?? null));

    if ($key === null) {
        $key = ws_wtable_link_cells_refusal($viewer, $columns, $cells['cells'], ws_wtable_cells_decode($row['cells'] ?? null));
    }

    if ($key === null) {
        $key = ws_wtable_person_cells_refusal($columns, $cells['cells'], ws_wtable_cells_decode($row['cells'] ?? null));
    }

    if ($key !== null) {
        return $key;
    }

    return array('ok' => true, 'cells' => $cells['cells'], 'error' => '', 'field' => '', 'status' => 200);
}

/**
 * Change a row's cells: the given ones laid over what it has, written only
 * while the row is still at the revision the change was made on.
 *
 * @param array      $viewer
 * @param array|null $table
 * @param array|null $row
 * @param mixed      $input cells, revision; via_message_id, the canvas a
 *                          live page writes through (page_bridge.php)
 * @return array ok, error, field, status, revision
 */
function ws_wtable_row_update($viewer, $table, $row, $input)
{
    // Checked and written under the table's key lock when it has a key, so
    // two writes at once cannot both find a key free.
    $table_id = is_array($table) ? (int) $table['id'] : 0;
    $taken = (($table_id > 0) && (ws_wtable_key_column(ws_wtable_columns($table_id)) !== null)) ? ws_wtable_key_lock($table_id) : false;

    try {
        return ws_wtable_row_update_write($viewer, $table, $row, $input);
    } finally {
        ws_wtable_key_unlock($table_id, $taken);
    }
}

/**
 * The write of ws_wtable_row_update(), under its lock.
 *
 * @return array
 */
function ws_wtable_row_update_write($viewer, $table, $row, $input)
{
    $check = ws_wtable_row_update_check($viewer, $table, $row, $input);

    if (!$check['ok']) {
        return $check + array('revision' => (int) ($row['revision'] ?? 0));
    }

    return ws_wtable_row_update_store($viewer, $table, $row, $check['cells'], $input);
}

/**
 * Write checked cells (ws_wtable_row_update_cells_check()) over a row,
 * only while it is still at the revision it was read on. The caller holds
 * the key lock; events as ws_wtable_row_create_store().
 *
 * @param array      $viewer
 * @param array      $table
 * @param array      $row
 * @param array      $checked column id => checked value
 * @param mixed      $input   via_message_id
 * @param array|null $events
 * @return array ok, error, field, status, revision
 */
function ws_wtable_row_update_store($viewer, $table, $row, $checked, $input, $events = null)
{
    $table_id = (int) $table['id'];
    $revision = (int) $row['revision'];
    $columns = ws_wtable_columns($table_id);
    $cells = ws_wtable_cells_merge($columns, ws_wtable_cells_decode($row['cells']), $checked);

    // The canvas the change came through, 0 for any other write: the row
    // names the last way it was written.
    $via = ws_wtable_via_ready() ? ", via_message_id = '" . ws_wtable_row_via_given($input) . "'" : '';

    db("UPDATE ws_wtable_rows SET cells = '" . e(ws_wtable_cells_encode($cells)) . "', revision = revision + 1,
            updated_by = '" . (int) $viewer['id'] . "', updated_at = '" . time() . "'" . $via . "
        WHERE id = '" . (int) $row['id'] . "' AND table_id = '" . $table_id . "' AND revision = '" . $revision . "'");

    if ((int) mysqli_affected_rows(db::$con) !== 1) {
        $now = ws_wtable_row($table_id, (int) $row['id']);

        if (!is_array($now)) {
            return ws_wtable_refusal('not_found', '', 404) + array('revision' => 0);
        }

        return ws_wtable_refusal('changed_meanwhile', 'revision', 409) + array('revision' => (int) $now['revision']);
    }

    ws_ref_source_write('wtable_row', array((int) $row['id'] => ws_wtable_row_ref_tokens($columns, $cells)));

    if (ws_wtable_row_events_on($events, 'notifications')) {
        ws_wtable_row_ask_tags($viewer, $table, (int) $row['id'], ws_wtable_cells_decode($row['cells']), $cells, ws_wtable_row_via_given($input));
    }

    ws_wtable_touch($table_id, ws_wtable_row_events_on($events, 'notifications'));
    ws_wtable_row_announce('updated', $table, (int) $row['id'], (int) $viewer['id'], array_keys($checked), $events);

    return array('ok' => true, 'error' => '', 'field' => '', 'status' => 200, 'revision' => $revision + 1);
}

/**
 * May the person delete a row? A revision, when given, must still be the
 * row's: a row changed since is not deleted unseen.
 *
 * @param array      $viewer
 * @param array|null $table
 * @param array|null $row
 * @param mixed      $input revision (optional)
 * @return array ok, error, field, status
 */
function ws_wtable_row_delete_check($viewer, $table, $row, $input = array())
{
    if (!ws_wtable_may(ws_wtable_access($viewer, $table), 'write')) {
        return ws_wtable_refusal('not_found', '', 404);
    }

    return ws_wtable_row_delete_revision_check($row, $input);
}

/**
 * Is a row there, and still at the revision a delete names (when it names
 * one)? The check of ws_wtable_row_delete_check() past its team access
 * test. Pure.
 *
 * @param array|null $row
 * @param mixed      $input revision (optional)
 * @return array ok, error, field, status
 */
function ws_wtable_row_delete_revision_check($row, $input = array())
{
    if (!is_array($row)) {
        return ws_wtable_refusal('not_found', '', 404);
    }

    $revision = ws_wtable_row_revision_given($input);

    if (($revision !== 0) && ($revision !== (int) $row['revision'])) {
        return ws_wtable_refusal('changed_meanwhile', 'revision', 409) + array('revision' => (int) $row['revision']);
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'status' => 200);
}

/**
 * Delete a row: it goes to the table's bin with its links
 * (ws_wtable_row_bin_put(), wtable_bin.php), the rows after it move up one,
 * and the table counts one fewer, only when this request is the one that
 * removed it. The copy is written first, so that a request stopped halfway
 * never loses the row; a copy whose row this request did not remove is
 * taken out again. The row links of other rows to it are cleared
 * (ws_wtable_links_clear()), links_cleared counting those rows.
 *
 * @param array      $viewer
 * @param array|null $table
 * @param array|null $row
 * @param mixed      $input revision (optional)
 * @return array ok, error, field, status, links_cleared
 */
function ws_wtable_row_delete($viewer, $table, $row, $input = array())
{
    $check = ws_wtable_row_delete_check($viewer, $table, $row, $input);

    if (!$check['ok']) {
        return $check;
    }

    return ws_wtable_row_delete_store($viewer, $table, $row, $input);
}

/**
 * The write of ws_wtable_row_delete() once its checks passed: the row into
 * the bin, out of the table; events as ws_wtable_row_create_store().
 *
 * @param array      $viewer id: who deleted it
 * @param array      $table
 * @param array      $row
 * @param mixed      $input  revision (optional)
 * @param array|null $events
 * @param bool       $to_bin false deletes the row for good, with no copy in
 *                           the bin: a row that goes with its submission
 * @return array ok, error, field, status, links_cleared
 */
function ws_wtable_row_delete_store($viewer, $table, $row, $input = array(), $events = null, $to_bin = true)
{
    $check = array('ok' => true, 'error' => '', 'field' => '', 'status' => 200);
    $table_id = (int) $table['id'];
    $where = "id = '" . (int) $row['id'] . "' AND table_id = '" . $table_id . "'";

    if (ws_wtable_row_revision_given($input) !== 0) {
        $where .= " AND revision = '" . (int) $row['revision'] . "'";
    }

    $stored = ws_wtable_row($table_id, (int) $row['id']);
    $bin_id = ($to_bin && is_array($stored)) ? ws_wtable_row_bin_put($stored, (int) $viewer['id']) : 0;

    if (ws_wtable_row_bin_copy_failed($to_bin && ws_wtable_bin_ready(), $stored, $bin_id)) {
        return ws_wtable_refusal('not_saved', '', 500);
    }

    db("DELETE FROM ws_wtable_rows WHERE " . $where);

    if ((int) mysqli_affected_rows(db::$con) !== 1) {
        ws_wtable_row_bin_drop($bin_id);

        return is_array(ws_wtable_row($table_id, (int) $row['id']))
            ? ws_wtable_refusal('changed_meanwhile', 'revision', 409)
            : ws_wtable_refusal('not_found', '', 404);
    }

    db("UPDATE ws_wtable_rows SET position = position - 1 WHERE table_id = '" . $table_id . "' AND position > '" . (int) $row['position'] . "'");
    db("UPDATE ws_wtables SET row_count = IF(row_count > 0, row_count - 1, 0), updated_at = '" . time() . "' WHERE id = '" . $table_id . "'");
    ws_ref_source_write('wtable_row', array((int) $row['id'] => array()));
    $check['links_cleared'] = ws_wtable_links_clear($table_id, (int) $row['id'], (int) $viewer['id']);
    // Its card in the channel draws it again (wtable_card.php).
    if (function_exists('ws_wtable_card_touch') && ws_wtable_row_events_on($events, 'notifications')) {
        ws_wtable_card_touch($table_id);
    }

    ws_wtable_row_announce('deleted', $table, $row, (int) $viewer['id'], array(), $events);

    return $check;
}

/**
 * May the person move a row, and where to? The place is a position among
 * the table's rows, 1 the first; one past the end lands last.
 *
 * @param array      $viewer
 * @param array|null $table
 * @param array|null $row
 * @param mixed      $input position
 * @return array ok, position, error, field, status
 */
function ws_wtable_row_move_check($viewer, $table, $row, $input)
{
    if (!ws_wtable_may(ws_wtable_access($viewer, $table), 'write') || !is_array($row)) {
        return ws_wtable_refusal('not_found', '', 404);
    }

    $position = is_array($input) ? ($input['position'] ?? null) : null;

    if (!ws_wtable_is_whole($position) || ((int) $position <= 0)) {
        return ws_wtable_refusal('position_invalid', 'position');
    }

    return array('ok' => true, 'position' => (int) $position, 'error' => '', 'field' => '', 'status' => 200);
}

/**
 * Move a row to another place: the rows between move one place to make room.
 * The row keeps its revision, its cells being what they were.
 *
 * @param array      $viewer
 * @param array|null $table
 * @param array|null $row
 * @param mixed      $input position
 * @return array ok, error, field, status, position
 */
function ws_wtable_row_move($viewer, $table, $row, $input)
{
    $check = ws_wtable_row_move_check($viewer, $table, $row, $input);

    if (!$check['ok']) {
        return $check + array('position' => 0);
    }

    $table_id = (int) $table['id'];
    $count = (int) db_value("SELECT COUNT(*) FROM ws_wtable_rows WHERE table_id = '" . $table_id . "'");
    $plan = ws_wtable_move_plan((int) $row['position'], $check['position'], $count);

    if ($plan['shift'] !== 0) {
        db("UPDATE ws_wtable_rows SET position = position + (" . (int) $plan['shift'] . ")
            WHERE table_id = '" . $table_id . "' AND position BETWEEN '" . (int) $plan['low'] . "' AND '" . (int) $plan['high'] . "' AND id <> '" . (int) $row['id'] . "'");
        db("UPDATE ws_wtable_rows SET position = '" . (int) $plan['to'] . "' WHERE id = '" . (int) $row['id'] . "' AND table_id = '" . $table_id . "'");
        ws_wtable_touch($table_id);
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'status' => 200, 'position' => $plan['to']);
}

/**
 * The tags a row's save adds, cell by cell: the added tags of every text
 * cell, the names of the columns they sit in, and the row's words for the
 * brief (the row's name cell, then each tagged cell). Pure.
 *
 * @param array $columns ws_wtable_columns()
 * @param array $before  cells before (empty for a new row)
 * @param array $after   cells now
 * @return array added (tags one space apart, '' for none), columns (names), text
 */
function ws_wtable_row_tags_added($columns, $before, $after)
{
    $added = array();
    $names = array();
    $lines = array();
    $name_cell = '';

    foreach ((array) $columns as $id => $column) {
        $value = $after[(string) $id] ?? null;

        if (!is_string($value) || ($value === '')) {
            continue;
        }

        if (($name_cell === '') || (function_exists('ws_wtable_is_key') && ws_wtable_is_key($column))) {
            $name_cell = (string) $column['name'] . ': ' . $value;
        }

        $old = $before[(string) $id] ?? '';
        $new_tags = ws_message_tags_added(is_string($old) ? $old : '', $value);

        if ($new_tags === '') {
            continue;
        }

        $added = array_merge($added, explode(' ', $new_tags));
        $names[] = (string) $column['name'];
        $lines[] = (string) $column['name'] . ': ' . $value;
    }

    if ($name_cell !== '' && !in_array($name_cell, $lines, true)) {
        array_unshift($lines, $name_cell);
    }

    return array('added' => implode(' ', array_values(array_unique($added))), 'columns' => $names, 'text' => empty($names) ? '' : implode("\n", $lines));
}

/**
 * After a row of a channel's table was saved: the tags it adds wake the
 * channel's agents they name, when the channel is an agent channel and its
 * manager wrote them (ws_message_item_tags_writer()), on one line in the
 * channel per save (ws_item_ask_line()). A row written through a canvas, or
 * of a table with no channel, asks nobody.
 *
 * @param array $viewer
 * @param array $table
 * @param int   $row_id
 * @param array $before cells before (empty for a new row)
 * @param array $after  cells now
 * @param int   $via    the canvas it was written through, 0 for none
 * @return string[] the agent values asked
 */
function ws_wtable_row_ask_tags($viewer, $table, $row_id, $before, $after, $via = 0)
{
    $channel_id = (int) ($table['channel_id'] ?? 0);

    if (((int) $via > 0) || ($channel_id <= 0) || !function_exists('ws_item_ask_line')) {
        return array();
    }

    $columns = ws_wtable_columns((int) $table['id']);
    $found = ws_wtable_row_tags_added($columns, (array) $before, (array) $after);
    $channel = ($found['added'] !== '') ? ws_channel($channel_id) : null;

    if (!is_array($channel) || !ws_message_item_tags_writer($viewer, $channel)) {
        return array();
    }

    $row = ws_wtable_row((int) $table['id'], (int) $row_id);
    $number = is_array($row) ? (int) ($row['number'] ?? $row['position'] ?? 0) : 0;
    $column = implode(', ', $found['columns']);

    return ws_item_ask_line($viewer, $channel, $found['added'], array(
        'kind'   => 'table',
        'name'   => (string) $table['name'],
        'where'  => 'row #' . $number . ' (id ' . (int) $row_id . '), column ' . $column,
        'text'   => ws_item_tag_excerpt($found['text'], $found['added']),
        'writer' => ws_person_name($viewer['id']),
        'route'  => 'GET /workspace/tables/' . (int) $table['id'] . '/rows/' . (int) $row_id,
    ), lang(array('string' => 'table "{var:1}", row #{var:2}, column {var:3}', 'vars' => array((string) $table['name'], $number, $column))));
}
