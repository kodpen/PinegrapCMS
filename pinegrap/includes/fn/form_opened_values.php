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
 * 'text'. A form names 'html' itself for a text its editor holds. Pure.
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
    // A field posted as a list compares by all of it.
    $value = is_array($value) ? json_encode($value) : $value;
    $value = is_bool($value) ? ($value ? '1' : '0') : trim(str_replace(array("\r\n", "\r"), "\n", (string) $value));

    if (($kind === 'number') || (($kind === 'number_null') && ($value !== ''))) {
        $value = number_format((float) $value, 8, '.', '');
    } elseif ($kind === 'date') {
        // To the minute, which is what the date and time boxes hold.
        $value = (strpos($value, '0000-00-00') === 0) ? '' : preg_replace('/ 00:00$/', '', substr($value, 0, 16));
    } elseif ($kind === 'html') {
        // The editor posts a text nobody touched with its own line breaks,
        // entities and closed tags.
        $value = preg_replace('/[\s\x{00A0}]+/u', '', html_entity_decode($value, ENT_QUOTES, 'UTF-8')) ?? $value;
        $value = str_replace('/>', '>', $value);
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
 * The fields a save takes from the record as it is stored now: nobody
 * changed them on the form, and the record moved meanwhile. A field the form
 * was not drawn with (a calendar made since) is one of them. A field whose
 * record did not move stays as posted. Pure.
 *
 * @param mixed $opened the posted hidden field, drawn from the form's fields
 * @param array $posted field => value as posted
 * @param array $stored field => value the form would be drawn with now
 * @param array $kinds  field => pg_form_opened_kind(), 'text' for one left out
 * @param array $groups lists of fields that only mean something together
 * @return array array(field names, the hidden field for the form if this save
 *               is refused and drawn again)
 */
function pg_form_opened_moved($opened, array $posted, array $stored, array $kinds = array(), array $groups = array())
{
    $kinds += array_fill_keys(array_keys($stored), 'text');
    $drawn = array();

    foreach (is_string($opened) ? explode(',', $opened) : array() as $part) {
        $pair = explode(':', $part);

        if (count($pair) === 2) {
            $drawn[$pair[0]] = $pair[1];
        }
    }

    if (!$drawn) {
        return array(array(), is_string($opened) ? $opened : '');
    }

    $untouched = pg_form_opened_untouched($opened, $posted + array_fill_keys(array_keys($stored), ''), $kinds, $groups);
    $moved = array();

    foreach ($stored as $field => $value) {
        $digest = pg_form_opened_digest($value, $kinds[$field]);

        if (!isset($drawn[$field]) || (in_array($field, $untouched, true) && ($drawn[$field] !== $digest))) {
            $moved[] = $field;
            $drawn[$field] = $digest;
        }
    }

    return array($moved, implode(',', array_map(function ($field) use ($drawn) {
        return $field . ':' . $drawn[$field];
    }, array_keys($drawn))));
}

/**
 * The posted fields with what pg_form_opened_moved() finds in them, before
 * the checks run, so they see what the save will write. A field that was not
 * posted counts as empty (a switch turned off). Pure.
 *
 * @param array $post
 * @param array $stored field => value the form would be drawn with now
 * @param array $kinds  field => kind: the fields that are compared
 * @param array $groups
 * @return array
 */
function pg_form_opened_keep(array $post, array $stored, array $kinds, array $groups = array())
{
    $stored = array_intersect_key($stored, $kinds);
    list($moved, $opened) = pg_form_opened_moved($post['opened_values'] ?? null, array_intersect_key($post, $stored), $stored, $kinds, $groups);

    foreach ($moved as $field) {
        $post[$field] = $stored[$field];
        $post['opened_values'] = $opened;
    }

    return $post;
}

/**
 * pg_form_opened_keep() for a form held in a liveform.
 *
 * @param liveform $liveform the posted form
 * @param array    $stored   field => value the form would be drawn with now
 * @param array    $kinds    'text' for a field left out
 * @param array    $groups
 * @return void
 */
function pg_form_opened_keep_liveform($liveform, array $stored, array $kinds = array(), array $groups = array())
{
    $post = array('opened_values' => $liveform->get_field_value('opened_values'));

    foreach (array_keys($stored) as $field) {
        $post[$field] = $liveform->get_field_value($field);
    }

    foreach (pg_form_opened_keep($post, $stored, $kinds + array_fill_keys(array_keys($stored), 'text'), $groups) as $field => $value) {
        if ($value !== $post[$field]) {
            $liveform->assign_field_value($field, $value);
        }
    }
}

/**
 * Fills a form with its stored values and the hidden field that remembers
 * them.
 *
 * @param liveform $liveform
 * @param array    $stored field => value
 * @param array    $kinds
 * @return void
 */
function pg_form_opened_fill($liveform, array $stored, array $kinds = array())
{
    foreach ($stored as $field => $value) {
        $liveform->assign_field_value($field, $value);
    }

    $liveform->assign_field_value('opened_values', pg_form_opened_text($stored, $kinds + array_fill_keys(array_keys($stored), 'text')));
}
