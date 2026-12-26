<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A form saved after its record changed: the screen carries, in one hidden
 * field, a short digest of every column as it was stored when the form was
 * drawn. The save reads the posted form as it always did, compares each
 * column with its digest and leaves the ones nobody changed as they are
 * stored now.
 *
 * Both sides are compared as the column stores them, so a money mask, a date
 * format or a line ending is no change. Digests and not the values, so a long
 * text is not sent twice.
 *
 * A form without the hidden field is written as posted.
 *
 * Loaded by the screens that use it, not by functions.php.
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
 * How a column compares: 'number', 'number_null' (NULL is not 0), 'date' or
 * 'text'. Pure.
 *
 * @param string $type the column's type as SHOW COLUMNS tells it
 * @param bool   $null whether it takes NULL
 * @return string
 */
function pg_form_opened_kind($type, $null)
{
    if (preg_match('/^(tinyint|smallint|mediumint|int|bigint|decimal|float|double)/i', (string) $type)) {
        return $null ? 'number_null' : 'number';
    }

    return preg_match('/^(date|timestamp)/i', (string) $type) ? 'date' : 'text';
}

/**
 * The kinds of a table's columns.
 *
 * @param string $table a table name written in the code
 * @return array column => kind
 */
function pg_form_opened_kinds($table)
{
    $kinds = array();

    foreach ((array) db_items("SHOW COLUMNS FROM " . $table) as $column) {
        $kinds[$column['Field']] = pg_form_opened_kind($column['Type'], $column['Null'] === 'YES');
    }

    return $kinds;
}

/**
 * The digest of a value, the same for every spelling the column stores
 * alike. Pure.
 *
 * @param mixed  $value a stored value or the one a save would write
 * @param string $kind  pg_form_opened_kind()
 * @return string
 */
function pg_form_opened_digest($value, $kind)
{
    $value = is_bool($value) ? ($value ? '1' : '0') : trim(str_replace(array("\r\n", "\r"), "\n", (string) $value));

    if (($kind === 'number') || (($kind === 'number_null') && ($value !== ''))) {
        $value = number_format((float) $value, 8, '.', '');
    } elseif ($kind === 'date') {
        // To the minute, which is what the date and time boxes hold.
        $value = (strpos($value, '0000-00-00') === 0) ? '' : preg_replace('/ 00:00$/', '', substr($value, 0, 16));
    }

    return substr(md5($value), 0, 12);
}

/**
 * The hidden field's value for a stored row. Pure.
 *
 * @param array $row   column => stored value
 * @param array $kinds column => kind; a column without one, or that the row
 *                     does not have, is left out
 * @return string
 */
function pg_form_opened_text(array $row, array $kinds)
{
    $parts = array();

    foreach ($kinds as $column => $kind) {
        if (array_key_exists($column, $row)) {
            $parts[] = $column . ':' . pg_form_opened_digest($row[$column], $kind);
        }
    }

    return implode(',', $parts);
}

/**
 * The hidden field.
 *
 * @param string $text pg_form_opened_text(), or what a refused save posted
 * @return string HTML
 */
function pg_form_opened_field($text)
{
    return '<input type="hidden" name="opened_values" value="' . h((string) $text) . '" autocomplete="off">';
}

/**
 * The columns a save would write that nobody changed on the form. Pure.
 *
 * @param mixed $opened the posted hidden field
 * @param array $values column => value the save would write
 * @param array $kinds  column => kind
 * @param array $groups lists of columns that only mean something together:
 *                      one of them changed counts as all of them changed
 * @return array column names
 */
function pg_form_opened_untouched($opened, array $values, array $kinds, array $groups = array())
{
    $digests = array();

    foreach (is_string($opened) ? explode(',', $opened) : array() as $part) {
        $pair = explode(':', $part);

        if (count($pair) === 2) {
            $digests[$pair[0]] = $pair[1];
        }
    }

    $untouched = array();

    foreach ($values as $column => $value) {
        if (isset($digests[$column], $kinds[$column]) && ($digests[$column] === pg_form_opened_digest($value, $kinds[$column]))) {
            $untouched[] = $column;
        }
    }

    foreach ($groups as $group) {
        $written = array_intersect($group, array_keys($values), array_keys($kinds));

        if (array_diff($written, $untouched)) {
            $untouched = array_diff($untouched, $group);
        }
    }

    return array_values($untouched);
}

/**
 * The posted fields with each one nobody changed on the form holding what is
 * stored now, so the checks and the save read it as if the form had been
 * opened a moment ago. The hidden field follows with it, for a form drawn
 * again after a refused save. Without the hidden field nothing changes. Pure.
 *
 * @param array $post   the posted fields; one that is missing is empty
 * @param array $stored field => what a form drawn now would hold
 * @param array $kinds  field => pg_form_opened_kind()
 * @param array $groups pg_form_opened_untouched()
 * @return array
 */
function pg_form_opened_keep(array $post, array $stored, array $kinds, array $groups = array())
{
    $values = array();

    foreach (array_keys($kinds) as $field) {
        $values[$field] = is_scalar($post[$field] ?? '') ? (string) ($post[$field] ?? '') : '';
    }

    foreach (pg_form_opened_untouched($post['opened_values'] ?? null, $values, $kinds, $groups) as $field) {
        $now = pg_form_opened_digest($stored[$field] ?? '', $kinds[$field]);

        if (array_key_exists($field, $stored) && ($now !== pg_form_opened_digest($values[$field], $kinds[$field]))) {
            $post[$field] = (string) $stored[$field];
            $post['opened_values'] = preg_replace('/(^|,)' . preg_quote($field, '/') . ':[^,]*/', '${1}' . $field . ':' . $now, $post['opened_values']);
        }
    }

    return $post;
}
