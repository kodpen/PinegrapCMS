<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - when a record an assistant reads was last changed, and by
 * whom, as the list screens show it. read_record hands on the fields a
 * change may set; this stands beside them as last_changed and no change
 * takes it.
 *
 * Where the time is kept is read from the table's own columns, and added to
 * the query that reads the record anyway, so no kind is listed here and no
 * query is spent. A kind that keeps no time says so.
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
 * The columns a table keeps the time of its last change in, and who made
 * it. "timestamp" is a change only beside "user": alone it may be the time
 * something was logged. A creation time is never one. Pure.
 *
 * @param callable $has    whether the table has a column: name => bool
 * @param string   $prefix what the table's own columns begin with (page for
 *                         page_id), '' where they begin with nothing
 * @return array at, by: column names, '' for one that is not there
 */
function ws_ai_changed_columns($has, $prefix = '')
{
    $pairs = array(
        array('last_modified_timestamp', 'last_modified_user_id', false),
        array('timestamp', 'user', true),
        array('updated_at', 'updated_by', false),
    );

    if ($prefix !== '') {
        array_unshift($pairs, array($prefix . '_timestamp', $prefix . '_user', true));
    }

    foreach ($pairs as $pair) {
        $by = $has($pair[1]);

        if ($has($pair[0]) && ($by || !$pair[2])) {
            return array('at' => $pair[0], 'by' => $by ? $pair[1] : '');
        }
    }

    return array('at' => '', 'by' => '');
}

/**
 * The last change as columns of a query that reads the table: __changed_at,
 * and __changed_by with the person's username where the table keeps one.
 * Begins with a comma; '' for a table that keeps no time.
 *
 * @param string $table
 * @param string $alias the table's alias in the query, '' for its name
 * @param string $key   the table's key, for columns named after it (page_id)
 * @return string SQL
 */
function ws_ai_changed_sql($table, $alias = '', $key = 'id')
{
    $columns = ws_ai_changed_columns(function ($column) use ($table) {
        return pg_schema_has($table, $column);
    }, (substr($key, -3) === '_id') ? substr($key, 0, -3) : '');

    if ($columns['at'] === '') {
        return '';
    }

    $from = '`' . (($alias !== '') ? $alias : $table) . '`.`';

    return ', ' . $from . $columns['at'] . '` AS __changed_at'
        . (($columns['by'] === '') ? '' : ', (SELECT changer.user_username FROM user AS changer WHERE changer.user_id = ' . $from . $columns['by'] . '`) AS __changed_by');
}

/**
 * The last change a row carries, to go on with what is told of the row.
 * Pure.
 *
 * @param array $row
 * @return array __changed_at and __changed_by, those the row has
 */
function ws_ai_changed_of($row)
{
    return array_intersect_key((array) $row, array('__changed_at' => 0, '__changed_by' => 0));
}

/**
 * What a record read says of its last change, in the site's zone, date
 * order and clock.
 *
 * @param array $row     with ws_ai_changed_sql()'s columns, where it has any
 * @param bool  $who     whether the record's own screen shows the asker who
 * @return array when, zone, by, told_only; note where no time is kept
 */
function ws_ai_changed_told($row, $who = true)
{
    $time = (int) ($row['__changed_at'] ?? 0);

    if ($time <= 0) {
        return array(
            'when'      => null,
            'note'      => array_key_exists('__changed_at', $row) ? 'No time of a change is kept for this record.' : 'The site does not keep when this was changed.',
            'told_only' => true,
        );
    }

    $out = array('when' => pg_short_time_text($time, 'date_and_time'), 'zone' => date_default_timezone_get());

    if ($who && !array_key_exists('__changed_by', $row)) {
        $out['by'] = 'The record does not keep who changed it.';
    } elseif ($who && ((string) $row['__changed_by'] !== '')) {
        $out['by'] = (string) $row['__changed_by'];
    }

    return $out + array('told_only' => true);
}

/**
 * A record's answer with its last change: from the columns it carries,
 * which are taken off it. An answer that already tells it, or an error,
 * stays as it is.
 *
 * @param array $line
 * @param bool  $who
 * @return array
 */
function ws_ai_changed_line($line, $who = true)
{
    $row = ws_ai_changed_of($line);
    unset($line['__changed_at'], $line['__changed_by']);

    if (!isset($line['error']) && !isset($line['last_changed'])) {
        $line['last_changed'] = ws_ai_changed_told($row, $who);
    }

    return $line;
}
