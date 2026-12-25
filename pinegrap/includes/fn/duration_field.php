<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The "Duration" kind of a form's or a collection's text box: a length of
 * time (a finish time, a call, a cooking time, a machine's hours), not a
 * time of day, so its hours have no end at 24.
 *
 * "1:30" is a minute and a half at a race and an hour and a half in a
 * recipe, so the field says its unit, and form_fields.collection_kind holds
 * both: 'duration:minutes' (hours and minutes), 'duration:seconds' and
 * 'duration:milliseconds' (parts of a second, up to three decimals).
 *
 * Whatever the unit, the value is stored as HH:MM:SS with leading zeros and
 * the parts of a second it has: '01:30:00', '00:59:07.25', '1250:00:00'. A
 * reader that knows no kinds prints it readably and sorts it right below
 * 100 hours, and a field given another unit keeps the length of every
 * stored value. A list that knows kinds sorts by the seconds.
 *
 * includes/record_files.php loads this file without the rest of the
 * software: what it calls there (pg_duration_unit(), pg_duration_read(),
 * pg_duration_seconds(), pg_duration_filter_sql()) needs only PHP.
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
 * The unit of a duration kind: 'minutes', 'seconds' or 'milliseconds'; '' for
 * any other kind. A duration without a unit it knows counts in seconds.
 *
 * @param mixed $kind form_fields.collection_kind
 * @return string
 */
function pg_duration_unit($kind)
{
    if (!is_string($kind) || !preg_match('/^\s*duration(?::([a-z]*))?\s*$/iD', $kind, $match)) {
        return '';
    }

    $unit = strtolower($match[1] ?? '');

    return in_array($unit, array('minutes', 'milliseconds'), true) ? $unit : 'seconds';
}

/**
 * The shapes a duration is written in, as patterns that PHP and MySQL read
 * alike (no '?', which would be a placeholder of a prepared query): 'full'
 * is H:MM:SS, 'short' two parts, H:MM where the unit is minutes and M:SS
 * elsewhere, and 'bare' the seconds of a sprint, 9.58, where parts of a
 * second count.
 *
 * @param string $unit
 * @return string[]
 */
function pg_duration_patterns($unit)
{
    $sixty = '[0-5]{0,1}[0-9]';
    $parts = '([.][0-9]{1,3}){0,1}';

    return array(
        'full'  => '^[0-9]{1,6}:' . $sixty . ':' . $sixty . $parts . '$',
        'short' => '^[0-9]{1,6}:' . $sixty . (($unit === 'minutes') ? '' : $parts) . '$',
        'bare'  => ($unit === 'milliseconds') ? '^' . $sixty . '[.][0-9]{1,3}$' : '',
    );
}

/**
 * A length as it is stored, read from what was typed, sent or imported: ''
 * for nothing, null for what cannot be read. The decimal mark is a comma or
 * a point; the digits and the colon may be those of an Arabic, Persian or
 * East Asian keyboard. Parts finer than the unit are refused, not cut off,
 * unless they are zeros (a workbook writes 1:30 as 01:30:00) or $any allows
 * them: a value stored before the field got its unit.
 *
 * @param mixed  $text
 * @param string $unit pg_duration_unit()
 * @param bool   $any
 * @return string|null
 */
function pg_duration_read($text, $unit, $any = false)
{
    if (!is_scalar($text)) {
        return null;
    }

    $text = strtr(trim((string) $text), pg_duration_marks());

    if ($text === '') {
        return '';
    }

    $patterns = array_filter(pg_duration_patterns($unit));
    $shape = '';

    foreach ($patterns as $name => $pattern) {
        if (($shape === '') && preg_match('/' . $pattern . '/D', $text)) {
            $shape = $name;
        }
    }

    if ($shape === '') {
        return null;
    }

    $time = explode(':', $text);

    if ($shape === 'bare') {
        $time = array('0', '0', $text);
    } elseif ($shape === 'short') {
        $time = ($unit === 'minutes') ? array($time[0], $time[1], '0') : array('0', $time[0], $time[1]);
    }

    $second = explode('.', $time[2]);
    $parts = rtrim($second[1] ?? '', '0');

    if (!$any && ((($unit !== 'milliseconds') && ($parts !== '')) || (($unit === 'minutes') && ((int) $second[0] > 0)))) {
        return null;
    }

    // 75:30 of a match is an hour, fifteen minutes and a half.
    $minutes = ((int) $time[0] * 60) + (int) $time[1];

    return sprintf('%02d:%02d:%02d', intdiv($minutes, 60), $minutes % 60, (int) $second[0]) . (($parts !== '') ? '.' . $parts : '');
}

/**
 * The digits and marks other keyboards write => those a stored value has.
 *
 * @return array
 */
function pg_duration_marks()
{
    static $marks = null;

    if ($marks === null) {
        $marks = array("\u{FF1A}" => ':', "\u{2236}" => ':', ',' => '.', "\u{066B}" => '.', "\u{FF0E}" => '.', "\u{FF0C}" => '.');

        // Arabic, Persian, Devanagari and full-width digits.
        foreach (array("\u{0660}", "\u{06F0}", "\u{0966}", "\u{FF10}") as $zero) {
            for ($digit = 0; $digit < 10; $digit++) {
                $marks[substr($zero, 0, -1) . chr(ord(substr($zero, -1)) + $digit)] = (string) $digit;
            }
        }
    }

    return $marks;
}

/**
 * The seconds of a value, as a plain decimal ('3547.25'), null when it is
 * empty or no length: what a stored value sorts, filters and averages by.
 *
 * @param mixed  $value
 * @param string $unit
 * @return string|null
 */
function pg_duration_seconds($value, $unit)
{
    $stored = pg_duration_read($value, $unit, true);

    if (($stored === null) || ($stored === '')) {
        return null;
    }

    $time = explode(':', $stored);
    $second = explode('.', $time[2]);

    return ((int) $time[0] * 3600 + (int) $time[1] * 60 + (int) $second[0]) . (isset($second[1]) ? '.' . $second[1] : '');
}

/**
 * A stored value as a page shows it, without the zeros nobody says: '1:59:07',
 * '59:07.25', '1:30' where the unit is minutes. A text that is no length, an
 * answer given before the field became one, is shown as it is.
 *
 * @param mixed       $value
 * @param string      $unit
 * @param string|null $point the page's decimal mark, null to read it
 * @return string
 */
function pg_duration_shown($value, $unit, $point = null)
{
    $stored = pg_duration_read($value, $unit, true);

    if (($stored === null) || ($stored === '')) {
        return (string) $value;
    }

    list($hours, $minutes, $seconds) = explode(':', $stored);

    if (($unit === 'minutes') && ($seconds === '00')) {
        return (int) $hours . ':' . $minutes;
    }

    if (strpos($seconds, '.') !== false) {
        $seconds = str_replace('.', ($point === null) ? pg_number_separators()['decimal'] : $point, $seconds);
    }

    // A minutes field keeps its hours beside stray seconds: 59:07 would read
    // as hours there.
    return (((int) $hours > 0) || ($unit === 'minutes'))
        ? (int) $hours . ':' . $minutes . ':' . $seconds
        : (int) $minutes . ':' . $seconds;
}

/**
 * The average of a field's lengths in the field's own unit, rounded, as a
 * stored value ('01:58:12').
 *
 * @param mixed  $seconds
 * @param string $unit
 * @return string
 */
function pg_duration_of_seconds($seconds, $unit)
{
    $parts = (int) round((float) $seconds * 1000);
    $step = array('minutes' => 60000, 'milliseconds' => 1)[$unit] ?? 1000;
    $parts = (int) round($parts / $step) * $step;
    $whole = intdiv($parts, 1000);
    $rest = rtrim(sprintf('%03d', $parts % 1000), '0');

    return sprintf('%02d:%02d:%02d', intdiv($whole, 3600), intdiv($whole, 60) % 60, $whole % 60) . (($rest !== '') ? '.' . $rest : '');
}

/**
 * How a length is written in a field of this unit, in words and by example:
 * the hint under the box.
 *
 * @param string $unit
 * @return string plain text
 */
function pg_duration_hint($unit)
{
    if ($unit === 'minutes') {
        return lang('Hours and minutes with a colon between them: 1:30 is an hour and a half, 0:45 is 45 minutes.');
    }

    if ($unit === 'milliseconds') {
        $point = pg_number_separators()['decimal'];

        return lang(array('string' => 'Minutes and seconds with a colon between them, hours before them if there are any: {var:1} or {var:2}.', 'vars' => array('4:05' . $point . '25', '1:04:05' . $point . '25')));
    }

    return lang(array('string' => 'Minutes and seconds with a colon between them, hours before them if there are any: {var:1} or {var:2}.', 'vars' => array('4:05', '1:04:05')));
}

/**
 * Why a value is not taken, with the form it expects.
 *
 * @param string $label the field's label
 * @param string $unit
 * @return string
 */
function pg_duration_refusal($label, $unit)
{
    if ($unit === 'minutes') {
        return lang(array('string' => 'Please write {var:1} as hours and minutes, such as 1:30.', 'vars' => $label));
    }

    $part = ($unit === 'milliseconds') ? pg_number_separators()['decimal'] . '25' : '';

    return lang(array('string' => 'Please write {var:1} as minutes and seconds, such as {var:2}, or with hours, {var:3}.', 'vars' => array($label, '4:05' . $part, '1:04:05' . $part)));
}

/**
 * An answer as a field of this kind stores it; a text that is no length, and
 * an answer to a field of another kind, as it came: pg_duration_answer_refusal()
 * says which one is not taken.
 *
 * @param array  $kinds    pg_coll_field_kinds() of the form
 * @param int    $field_id
 * @param string $answer
 * @return string
 */
function pg_duration_answer($kinds, $field_id, $answer)
{
    $unit = pg_duration_unit($kinds[(int) $field_id]['kind'] ?? '');
    $stored = ($unit === '') ? null : pg_duration_read($answer, $unit);

    return ($stored === null) ? $answer : $stored;
}

/**
 * Why a field does not take an answer, '' when it does or is of another kind.
 *
 * @param array  $kinds
 * @param int    $field_id
 * @param mixed  $answer
 * @param string $label the field's label
 * @return string plain text
 */
function pg_duration_answer_refusal($kinds, $field_id, $answer, $label)
{
    $unit = pg_duration_unit($kinds[(int) $field_id]['kind'] ?? '');

    return (($unit === '') || (pg_duration_read($answer, $unit) !== null)) ? '' : pg_duration_refusal($label, $unit);
}

/**
 * Checks and cleans one posted duration (pg_coll_check_field()). A value the
 * screen opened with ("<field id>_was") passes with parts finer than the
 * unit, so a field changed from seconds to minutes loses none on a save that
 * did not touch it.
 *
 * @param liveform $liveform
 * @param array    $field form_fields row: id
 * @param string   $unit
 * @param string   $label the field's label, escaped
 */
function pg_duration_check_field($liveform, $field, $unit, $label)
{
    $value = $liveform->get_field_value($field['id']);
    $was = json_decode((string) $liveform->get_field_value($field['id'] . '_was'), true);
    $kept = is_scalar($value) && is_array($was) && in_array(trim((string) $value), $was, true);
    $stored = pg_duration_read(($value === null) ? '' : $value, $unit, $kept);

    if ($stored === null) {
        $liveform->mark_error($field['id'], pg_duration_refusal($label, $unit));
    } elseif ($stored !== (string) $value) {
        $liveform->assign_field_value($field['id'], $stored);
    }
}

/**
 * The seconds of a stored value in SQL, as pg_duration_seconds() reads it,
 * NULL for an empty value or a text that is no length.
 *
 * @param string $data SQL naming a column
 * @param string $unit
 * @return string
 */
function pg_duration_seconds_sql($data, $unit)
{
    $data = "REPLACE(TRIM($data), ',', '.')";
    $first = "CAST(SUBSTRING_INDEX($data, ':', 1) AS DECIMAL(12,3))";
    $last = "CAST(SUBSTRING_INDEX($data, ':', -1) AS DECIMAL(12,3))";
    $middle = "CAST(SUBSTRING_INDEX(SUBSTRING_INDEX($data, ':', 2), ':', -1) AS DECIMAL(12,3))";
    $scale = ($unit === 'minutes') ? array(3600, 60) : array(60, 1);
    $patterns = pg_duration_patterns($unit);

    return "(CASE WHEN $data REGEXP '" . $patterns['full'] . "' THEN $first * 3600 + $middle * 60 + $last"
        . " WHEN $data REGEXP '" . $patterns['short'] . "' THEN $first * " . $scale[0] . " + $last * " . $scale[1]
        . (($patterns['bare'] !== '') ? " WHEN $data REGEXP '" . $patterns['bare'] . "' THEN $last" : '')
        . ' ELSE NULL END)';
}

/**
 * The ORDER BY part that sorts a duration field (joined as $alias) by its
 * length; a record without one, or with a text that is none, comes last in
 * either direction.
 *
 * @param string $alias
 * @param string $unit
 * @param string $direction ASC or DESC
 * @return string
 */
function pg_duration_order_sql($alias, $unit, $direction)
{
    $seconds = pg_duration_seconds_sql(preg_replace('/[^a-z0-9_]/i', '', (string) $alias) . '.data', $unit);

    return "($seconds IS NULL) ASC, $seconds " . ((strtoupper((string) $direction) === 'ASC') ? 'ASC' : 'DESC');
}

/**
 * A list filter that compares a duration field with a length: a condition on
 * `forms`, by the seconds. '' for "contains", which reads the text, and for
 * an empty value; a value that is no length matches no record. A record
 * without a length is neither shorter nor longer than one, and is not equal
 * to any.
 *
 * @param int    $field_id
 * @param string $unit
 * @param string $operator the filter's operator
 * @param string $value
 * @return string
 */
function pg_duration_filter_sql($field_id, $unit, $operator, $value)
{
    $signs = array(
        'is equal to' => '=', 'is not equal to' => '=',
        'is less than' => '<', 'is less than or equal to' => '<=',
        'is greater than' => '>', 'is greater than or equal to' => '>=',
    );

    if (!isset($signs[$operator]) || (trim((string) $value) === '')) {
        return '';
    }

    $seconds = pg_duration_seconds($value, $unit);

    if ($seconds === null) {
        return '(TRUE = FALSE)';
    }

    return (($operator === 'is not equal to') ? 'NOT ' : '')
        . "EXISTS (SELECT 1 FROM form_data WHERE (form_data.form_id = forms.id) AND (form_data.form_field_id = '" . (int) $field_id . "') AND ("
        . pg_duration_seconds_sql('form_data.data', $unit) . ' ' . $signs[$operator] . ' ' . $seconds . '))';
}

/**
 * Draws the hint under each duration box among a form element's children, and
 * names it to a screen reader (aria-describedby). A box the designer already
 * described keeps their words. The hint of a box in a Bootstrap group stands
 * under the group, whose corners and label need the box alone.
 *
 * @param array $tree an element of the form's tree, changed in place
 * @param array $map  the form's fields by lower-case name (pg_cf_field_map())
 */
function pg_duration_draw_hints(&$tree, $map)
{
    $grouped = function ($node) {
        return (bool) preg_match('/(?:^|\s)(?:input-group|form-floating)(?:\s|$)/', (string) (_pg_cf_node_attrs($node)['class'] ?? '') . ' ' . (string) ($node['props']['cssClass'] ?? ''));
    };
    $draw = function (&$node) use ($map) {
        if (!is_array($node) || (strtolower((string) ($node['props']['tag'] ?? '')) !== 'input')) {
            return null;
        }

        $attrs = _pg_cf_node_attrs($node);
        $row = $map[mb_strtolower(pg_cf_clean_field_name($attrs['name'] ?? ''), 'UTF-8')] ?? null;
        $unit = $row ? pg_duration_unit(pg_coll_field_kind($row['collection_kind'] ?? '', (string) ($row['type'] ?? ''))) : '';

        if (($unit === '') || (strtolower((string) ($attrs['type'] ?? '')) === 'hidden') || (trim((string) ($attrs['aria-describedby'] ?? '')) !== '')) {
            return null;
        }

        $id = 'cf_' . (int) $row['id'] . '_hint';
        $node['props']['_attrs'] = (isset($node['props']['_attrs']) && is_array($node['props']['_attrs'])) ? $node['props']['_attrs'] : array();
        $node['props']['_attrs'][] = array('name' => 'aria-describedby', 'value' => $id);

        return array('type' => 'content', 'children' => array(), 'props' => array('contentType' => 'custom_html',
            'html' => '<span class="form-text d-block" id="' . $id . '">' . h(pg_duration_hint($unit)) . '</span>'));
    };

    if (empty($tree['children']) || !is_array($tree['children']) || $grouped($tree)) {
        return;
    }

    $children = array();

    foreach ($tree['children'] as $child) {
        $hints = array($draw($child));

        if (is_array($child) && !empty($child['children']) && is_array($child['children']) && $grouped($child)) {
            foreach ($child['children'] as $i => $inner) {
                $hints[] = $draw($inner);
                $child['children'][$i] = $inner;
            }
        }

        $children[] = $child;
        $children = array_merge($children, array_values(array_filter($hints)));
    }

    $tree['children'] = $children;
}
