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
    if (is_array($value)) {
        $value = array_map(function ($one) {
            return is_scalar($one) ? trim((string) $one) : '';
        }, array_values($value));

        // The ids of a picker, in whatever order they stand.
        if ($kind === 'list') {
            $value = array_unique($value);
            sort($value, SORT_STRING);
        }

        $value = json_encode($value);
    } elseif ($kind === 'switch') {
        $value = empty($value) ? '0' : '1';
    } elseif ($kind === 'amount') {
        // As typed in the panel's separators.
        $value = pg_normalize_amount($value);
        $value = is_numeric($value) ? number_format((float) $value, 4, '.', '') : $value;
    } elseif ($kind === 'html') {
        // The rich text editor's own spacing, entities, closed tags and order
        // of a tag's attributes.
        $value = preg_replace_callback('/<(\/?[a-z][^<>]*?)\s*\/?>/i', function ($tag) {
            preg_match_all('/[^\s"\'=<>]+(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'<>]+))?/', $tag[1], $parts);
            sort($parts[0], SORT_STRING);

            return '<' . implode(' ', $parts[0]) . '>';
        }, (string) $value) ?? $value;
        $value = preg_replace('/[\s\x{00A0}]+/u', '', html_entity_decode((string) $value, ENT_QUOTES, 'UTF-8')) ?? $value;
    }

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

/*
 * A form whose save reads the posted fields themselves: $now is what the
 * form would show for the record as it is stored, field => value.
 */

/**
 * The kinds of a form's fields, told by the values: true and false are a box
 * that posts nothing while off, a list the choices of a picker, a whole
 * number a number, else text. Pure.
 *
 * @param array $now
 * @param array $own field => 'amount' (a money box), 'rows' (a list whose
 *                   order counts) or 'html' (a rich text box)
 * @return array field => kind
 */
function pg_form_opened_field_kinds(array $now, array $own = array())
{
    return $own + array_map(function ($value) {
        return is_bool($value) ? 'switch' : (is_array($value) ? 'list' : (is_int($value) ? 'number' : 'text'));
    }, $now);
}

/**
 * The hidden field for such a form.
 *
 * @param array $now
 * @param array $own
 * @param mixed $carried the opened_values a refused save left in the session
 *                       (pg_form_opened_post()'s), for a form drawn again
 *                       from there; '' for one drawn from $now
 * @return string HTML
 */
function pg_form_opened_fields(array $now, array $own = array(), $carried = '')
{
    return pg_form_opened_field((is_string($carried) && ($carried !== '')) ? $carried : pg_form_opened_text($now, pg_form_opened_field_kinds($now, $own)));
}

/**
 * The fields of a save that take the value stored now: those nobody changed
 * on the form while the record did, and those the form was not drawn with. An
 * untouched field whose record did not change is not named: what the form
 * posts for it is what is stored. Pure.
 *
 * @param mixed $opened the posted opened_values; without them no field is named
 * @param array $values field => value the save would write; one left out was
 *                      not posted
 * @param array $now
 * @param array $own
 * @param array $groups pg_form_opened_untouched()
 * @return array field names, all of them keys of $now
 */
function pg_form_opened_names($opened, array $values, array $now, array $own = array(), array $groups = array())
{
    if (!is_string($opened) || ($opened === '')) {
        return array();
    }

    $kinds = pg_form_opened_field_kinds($now, $own);
    $values = array_intersect_key($values, $kinds) + array_map(function ($kind) {
        return in_array($kind, array('list', 'rows'), true) ? array() : '';
    }, $kinds);
    $untouched = pg_form_opened_untouched($opened, $values, $kinds, $groups);
    $drawn = explode(',', $opened);
    $names = array_map(function ($part) {
        return explode(':', $part)[0];
    }, $drawn);

    return array_values(array_filter(array_keys($now), function ($field) use ($now, $kinds, $untouched, $drawn, $names) {
        return !in_array($field, $names, true)
            || (in_array($field, $untouched, true) && !in_array(pg_form_opened_text($now, array($field => $kinds[$field])), $drawn, true));
    }));
}

/**
 * The posted form, with every field of pg_form_opened_names() as the form
 * would post it now, so its checks and its save run over the record as it is stored. Its
 * opened values follow, for a form drawn again after a refusal. Without them
 * it is returned as posted. Pure.
 *
 * @param array $post   $_POST
 * @param array $now
 * @param array $own
 * @param array $groups pg_form_opened_untouched()
 * @return array
 */
function pg_form_opened_post(array $post, array $now, array $own = array(), array $groups = array())
{
    $opened = $post['opened_values'] ?? null;

    $taken = pg_form_opened_names($opened, $post, $now, $own, $groups);

    foreach ($taken as $field) {
        unset($post[$field]);

        if (!is_bool($now[$field])) {
            $post[$field] = is_array($now[$field]) ? array_map('strval', $now[$field]) : (string) $now[$field];
        } elseif ($now[$field]) {
            $post[$field] = '1';
        }
    }

    // A field somebody typed in keeps the value it was drawn with, so one
    // set back to that is untouched still.
    if ($taken) {
        $post['opened_values'] = implode(',', array_filter(explode(',', $opened), function ($part) use ($taken) {
            return !in_array(explode(':', $part)[0], $taken, true);
        })) . ',' . pg_form_opened_text($now, array_intersect_key(pg_form_opened_field_kinds($now, $own), array_flip($taken)));
    }

    return $post;
}
