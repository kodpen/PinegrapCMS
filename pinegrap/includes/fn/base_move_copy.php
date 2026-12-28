<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The copy a part of the move to another base currency (base_move.php) takes
 * of amounts that staff may save while the job runs.
 *
 * Such an amount names no currency: saved after the change it is in the new
 * base already and must not get the rate again. So the amounts are copied
 * when the move is opened, before the new base is written, and one is
 * converted only while it is what the copy says, compared as the text the
 * column holds. One that differs was saved since; a row that is not in the
 * copy was made since. It is asked value by value: a form posts back every
 * amount of its row, so a row's date tells nothing of the ones nobody
 * touched.
 *
 * The copy is kept in config_text, cut into texts named
 * base_currency_move_<part>_<number>, each with rows of one table:
 *   {"table": "products", "rows": [[<key>, "<value>", ...], ...]}
 * the values in the order of pg_base_move_copy_columns(), then the second key
 * column when the table has one. Planning a row twice is harmless: once
 * converted it is not what the copy says any more.
 *
 * A part names its tables, table => description:
 *   key      the key column, 'id' when not named
 *   by       a second key column, for a table without a key of one column
 *   fixed    column => value every row has: written in the statement too
 *   amounts  columns with an amount
 *   text     column => a name for the part: a text with amounts inside
 *   digest   those of 'text' the copy keeps only as their MD5
 *   keep     a function (row) that answers what the copy holds of a row,
 *            column => value, when that is not what the columns hold; null
 *            leaves the row out
 *   read     column => expression it is read with
 *   from, where  a join and a condition for the rows
 *   touch    a column that gets the time of the write
 * and gives a function that says what a row gets (pg_base_move_copy_writes()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Bytes of one text of the copy (config_text keeps 65,535).
define('PG_BASE_MOVE_COPY_BYTES', 60000);

// Rows gathered before they are written as texts.
define('PG_BASE_MOVE_COPY_ROWS', 2000);

// Bytes of JSON the writes of one batch may take beside the rest of the
// move's record.
define('PG_BASE_MOVE_COPY_BATCH_BYTES', 48000);

/**
 * The columns copied, in the copy's order. Pure.
 *
 * @param array $about  a table's description
 * @return array
 */
function pg_base_move_copy_columns(array $about)
{
    return array_merge($about['amounts'] ?? array(), array_keys($about['text'] ?? array()));
}

/**
 * Rows of a table as texts of the copy. Pure.
 *
 * @param string $table
 * @param array  $rows   lists: key, values, second key
 * @return array  texts
 */
function pg_base_move_copy_texts($table, array $rows)
{
    $head = '{"table":"' . $table . '","rows":[';
    $texts = array();
    $text = '';

    foreach ($rows as $row) {
        $row = (string) json_encode($row);

        if (($text !== '') && (strlen($head) + strlen($text) + strlen($row) + 3 > PG_BASE_MOVE_COPY_BYTES)) {
            $texts[] = $head . $text . ']}';
            $text = '';
        }

        $text .= (($text === '') ? '' : ',') . $row;
    }

    if ($text !== '') {
        $texts[] = $head . $text . ']}';
    }

    return $texts;
}

/**
 * Reads rows of a table.
 *
 * @param string     $table
 * @param array      $about
 * @param array|null $keys  only these keys; null for all, those without an
 *                          amount left out
 * @return mysqli_result|null  each: the key as pg_key, the second as pg_by
 *                             ('' without one), the columns
 */
function pg_base_move_copy_read($table, array $about, $keys = null)
{
    $select = array($table . "." . ($about['key'] ?? 'id') . " AS pg_key", (isset($about['by']) ? $table . "." . $about['by'] : "''") . " AS pg_by");

    foreach (pg_base_move_copy_columns($about) as $column) {
        $select[] = ($about['read'][$column] ?? $table . "." . $column) . " AS " . $column;
    }

    $result = db_q("SELECT " . implode(', ', $select) . pg_base_move_copy_from($table, $about, $keys) . (($keys === null) ? " ORDER BY pg_by, pg_key" : ""));

    return ($result instanceof mysqli_result) ? $result : null;
}

/**
 * The rows of pg_base_move_copy_read(), from FROM on. Pure but for escaping.
 *
 * @param string     $table
 * @param array      $about
 * @param array|null $keys
 * @return string  SQL
 */
function pg_base_move_copy_from($table, array $about, $keys = null)
{
    $where = isset($about['where']) ? array($about['where']) : array();
    $any = array();

    foreach (pg_base_move_copy_columns($about) as $column) {
        $any[] = $table . "." . $column . (isset($about['text'][$column]) ? " <> ''" : " <> 0");
    }

    foreach ($about['fixed'] ?? array() as $column => $value) {
        $where[] = $table . "." . $column . " = '" . e($value) . "'";
    }

    $where[] = ($keys === null)
        ? "(" . implode(" OR ", $any) . ")"
        : $table . "." . ($about['key'] ?? 'id') . " IN (" . implode(', ', array_map('intval', $keys)) . ")";

    return " FROM " . ($about['from'] ?? $table) . " WHERE " . implode(' AND ', $where);
}

/**
 * How many rows of its tables a part would convert now, for the question
 * before a move. Reads only.
 *
 * @param array $tables
 * @return array  table => rows; a table without any, or not read, is missing
 */
function pg_base_move_copy_count(array $tables)
{
    $counts = array();

    foreach ($tables as $table => $about) {
        if (!pg_schema_has($table)) {
            continue;
        }

        if (isset($about['keep'])) {
            $result = pg_base_move_copy_read($table, $about);
            $count = 0;

            while (($result !== null) && ($row = mysqli_fetch_assoc($result))) {
                $count += (call_user_func($about['keep'], $row) === null) ? 0 : 1;
            }
        } else {
            $count = (int) db_value("SELECT COUNT(*)" . pg_base_move_copy_from($table, $about));
        }

        if ($count > 0) {
            $counts[$table] = $count;
        }
    }

    return $counts;
}

/**
 * Takes a part's copy, a text at a time.
 *
 * @param string   $part
 * @param array    $tables  table => description
 * @param callable $fits    (table, row): whether the row's amounts can be
 *                          kept in the new base
 * @return array|string|null  the part's first place: n (the text), at (the
 *                            row in it), of (how many texts); the name of a
 *                            table with an amount that does not fit; null
 *                            when a query failed
 */
function pg_base_move_copy_take($part, array $tables, $fits)
{
    $of = 0;

    $save = function ($table, array $rows) use ($part, &$of) {
        foreach (pg_base_move_copy_texts($table, $rows) as $text) {
            if (!pg_config_text_save('base_currency_move_' . $part . '_' . ($of + 1), $text)) {
                return false;
            }

            $of++;
        }

        return true;
    };

    foreach ($tables as $table => $about) {
        if (!pg_schema_has($table)) {
            continue;
        }

        $result = pg_base_move_copy_read($table, $about);

        if ($result === null) {
            return null;
        }

        $rows = array();

        while ($read = mysqli_fetch_assoc($result)) {
            if (!call_user_func($fits, $table, $read)) {
                return (string) $table;
            }

            $held = isset($about['keep']) ? call_user_func($about['keep'], $read) : $read;

            if ($held === null) {
                continue;
            }

            $row = array((int) $read['pg_key']);

            foreach (pg_base_move_copy_columns($about) as $column) {
                $row[] = (in_array($column, $about['digest'] ?? array(), true) && ($held[$column] !== null)) ? md5($held[$column]) : $held[$column];
            }

            if (isset($about['by'])) {
                $row[] = (int) $read['pg_by'];
            }

            $rows[] = $row;

            if (count($rows) >= PG_BASE_MOVE_COPY_ROWS) {
                if (!$save($table, $rows)) {
                    return null;
                }

                $rows = array();
            }
        }

        if (!$save($table, $rows)) {
            return null;
        }
    }

    return array('n' => 1, 'at' => 0, 'of' => $of);
}

/**
 * Removes a part's copy.
 *
 * @param string $part  '' for every part's
 * @return bool
 */
function pg_base_move_copy_drop($part = '')
{
    return db_q("DELETE FROM config_text WHERE name LIKE ?", array('base\\_currency\\_move\\_' . (($part === '') ? '' : str_replace('_', '\\_', $part) . '\\_') . '%')) !== false;
}

/**
 * The writes of rows of the copy, rows with the same values in one, as many
 * as fit the record. Pure.
 *
 * @param string   $table
 * @param array    $about
 * @param array    $rows    of the copy
 * @param array    $now     "key|second key" => the row's columns as they are;
 *                          a row deleted since is missing
 * @param callable $values  (table, columns now, columns of the copy): was,
 *                          set, and any other name => bool, counted
 * @param int      $time    the time of the write
 * @param int      $bytes   JSON the writes may take
 * @return array  writes, counts, taken (how many of the rows)
 */
function pg_base_move_copy_writes($table, array $about, array $rows, array $now, $values, $time, $bytes = PG_BASE_MOVE_COPY_BATCH_BYTES)
{
    $columns = pg_base_move_copy_columns($about);
    $writes = array();
    $counts = array();
    $size = 2;
    $taken = 0;

    foreach ($rows as $row) {
        $id = (int) array_shift($row);
        $by = isset($about['by']) ? array_pop($row) : '';

        if (!isset($now[$id . '|' . $by])) {
            $taken++;
            continue;
        }

        // A copy taken before an update added a column lacks its last amount,
        // which was 0 then: a new column starts empty.
        $row = array_pad($row, count($columns), '0');
        $what = call_user_func($values, $table, $now[$id . '|' . $by], array_combine($columns, $row));

        if ($what['set'] !== array()) {
            $write = array('table' => $table, 'ids' => array(), 'was' => $what['was'], 'set' => $what['set']);

            if (isset($about['key'])) {
                $write['key'] = $about['key'];
            }

            if (isset($about['by']) || isset($about['fixed'])) {
                $write['where'] = isset($about['by']) ? array($about['by'] => (int) $by) : $about['fixed'];
            }

            if (isset($about['touch'])) {
                $write['set'][$about['touch']] = (int) $time;
            }

            $same = (string) json_encode($write);
            $size += strlen((string) $id) + 1 + (isset($writes[$same]) ? 0 : strlen($same) + 1);

            // The first row always goes in, or the place would never move.
            if (($size > (int) $bytes) && ($taken > 0)) {
                break;
            }

            $writes[$same] = $writes[$same] ?? $write;
            $writes[$same]['ids'][] = $id;
            $counts[$table] = ($counts[$table] ?? 0) + 1;
        }

        foreach (array_diff_key($what, array('was' => 0, 'set' => 0)) as $name => $met) {
            if ($met) {
                $counts[$name] = ($counts[$name] ?? 0) + 1;
            }
        }

        $taken++;
    }

    return array('writes' => array_values($writes), 'counts' => $counts, 'taken' => $taken);
}

/**
 * The next batch of a part (base_move.php) from its copy. A text is left only
 * by a batch that read nothing and had no row to try again: until then the
 * record's "again" is of that text's table.
 *
 * @param string   $part
 * @param array    $tables
 * @param array    $place   pg_base_move_copy_take(), kept with what else the
 *                          part added
 * @param array    $again   keys of rows changed between a plan and its write
 * @param int      $limit
 * @param callable $values  pg_base_move_copy_writes()
 * @return array|null  null when a read failed; without writes and with
 *                     place['n'] above place['of'] the copy is through
 * @throws RuntimeException when a text of the copy is gone
 */
function pg_base_move_copy_plan($part, array $tables, array $place, array $again, $limit, $values)
{
    $batch = array('writes' => array(), 'place' => $place, 'done' => false, 'counts' => array());
    $name = 'base_currency_move_' . $part . '_' . (int) $place['n'];
    $result = db_q("SELECT value FROM config_text WHERE name = ?", array($name));

    if (!($result instanceof mysqli_result)) {
        return null;
    }

    $copy = json_decode((string) (mysqli_fetch_row($result)[0] ?? ''), true);

    if (!is_array($copy) || !isset($tables[$copy['table']])) {
        throw new RuntimeException('Base currency move: ' . $name . ' cannot be read.');
    }

    // A key without its second one may name rows already converted too; those
    // are not what the copy says any more. Rows not reached yet keep their turn.
    $rows = ($again === array())
        ? array_slice($copy['rows'], (int) $place['at'], max(1, (int) $limit))
        : array_values(array_filter(array_slice($copy['rows'], 0, (int) $place['at']), function ($row) use ($again) {
            return in_array((int) $row[0], $again, true);
        }));

    if ($rows === array()) {
        $batch['place'] = array('n' => $place['n'] + 1, 'at' => 0) + $place;

        return $batch;
    }

    $about = $tables[$copy['table']];
    $result = pg_base_move_copy_read($copy['table'], $about, array_unique(array_column($rows, 0)));

    if ($result === null) {
        return null;
    }

    $now = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $now[$row['pg_key'] . '|' . $row['pg_by']] = $row;
    }

    // Rows tried again come alone and are not cut: they fitted before.
    $built = pg_base_move_copy_writes($copy['table'], $about, $rows, $now, $values, time(), ($again === array()) ? PG_BASE_MOVE_COPY_BATCH_BYTES : PHP_INT_MAX);

    if ($again === array()) {
        $batch['place']['at'] = (int) $place['at'] + $built['taken'];
        $batch['counts'] = $built['counts'];
    }

    return array('writes' => $built['writes']) + $batch;
}
