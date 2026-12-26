<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Weights and sizes in the Workspace's record changes. A product's weight is
 * kept in pounds and its length, width and height in inches, whatever the
 * site's Units are (Site Settings › Ecommerce › Shipping). A change takes
 * the unit beside the figure ("300 g", "12 in"); a bare figure stays pounds
 * or inches, as every application sends it. What a person reads (a card, the
 * change list, a decision, a log line) and types (the record drawer, the
 * drawer of a card) is in the site's Units.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/measure_units.php');

/**
 * The kinds of change with their weights and sizes marked: the limit of a
 * decimal field named weight, length, width or height carries the name as
 * its fifth entry, which ws_change_measure() reads. Pure.
 *
 * @param array $types ws_change_types()
 * @return array
 */
function ws_change_measures_marked($types)
{
    foreach ($types as $key => $type) {
        foreach (array('fields', 'create', 'update') as $part) {
            foreach (array('weight', 'length', 'width', 'height') as $name) {
                if ((($type[$part][$name][0] ?? '') === 'decimal') && is_array($type[$part][$name][1])) {
                    $types[$key][$part][$name][1][4] = $name;
                }
            }
        }
    }

    return $types;
}

/**
 * What a field measures: 'weight', 'length', 'width' or 'height'; '' for a
 * field that is no weight or size. Pure.
 *
 * @param array|null $field ws_change_field()
 * @return string
 */
function ws_change_measure($field)
{
    return ((($field[0] ?? '') === 'decimal') && is_array($field[1])) ? (string) ($field[1][4] ?? '') : '';
}

/**
 * The unit a bare figure of the field is in, as an application reads it.
 *
 * @param string $measure ws_change_measure()
 * @return string
 */
function ws_change_measure_stored_unit($measure)
{
    return ($measure === 'weight') ? 'pounds' : 'inches';
}

/**
 * A value as the record keeps it: "300 g" as its pounds, anything else as it
 * came (a bare figure, or a text the field's own reader refuses).
 *
 * @param string $measure ws_change_measure()
 * @param mixed  $value
 * @return mixed
 */
function ws_change_measure_value($measure, $value)
{
    $stored = pg_measure_with_unit($value, $measure);

    return ($stored === null) ? $value : $stored;
}

/**
 * A figure a person typed on a screen whose box is in the site's Units, with
 * that unit beside it when they wrote none.
 *
 * @param array|null $field  ws_change_field()
 * @param mixed      $value
 * @param bool|null  $metric null for the site's choice
 * @return mixed
 */
function ws_change_measure_typed($field, $value, $metric = null)
{
    $measure = ws_change_measure($field);

    if (($measure === '') || !is_scalar($value) || !preg_match('/^-?[\d.,]+$/', trim((string) $value))
        || !(($metric === null) ? pg_site_metric_units() : $metric)) {
        return $value;
    }

    return trim((string) $value) . (($measure === 'weight') ? ' kg' : ' cm');
}

/**
 * ws_change_measure_typed() for the fields of one save.
 *
 * @param array|null $kind   a kind of ws_change_types()
 * @param mixed      $values name => value
 * @param bool|null  $metric null for the site's choice
 * @return mixed
 */
function ws_change_measures_typed($kind, $values, $metric = null)
{
    if (!is_array($values) || !is_array($kind)) {
        return $values;
    }

    foreach ($values as $name => $value) {
        $values[$name] = ws_change_measure_typed(ws_change_field($kind, (string) $name), $value, $metric);
    }

    return $values;
}

/**
 * A stored figure as a box in the site's Units shows it; any other field's
 * value as it is.
 *
 * @param array|null $field  ws_change_field()
 * @param mixed      $stored
 * @param bool|null  $metric null for the site's choice
 * @return mixed
 */
function ws_change_measure_box($field, $stored, $metric = null)
{
    $measure = ws_change_measure($field);
    $held = (($measure === '') || is_array($stored) || ((string) $stored === '')) ? null : ws_change_value($field, $stored);

    return ($held === null) ? $stored : pg_pb_measure_for_screen($held, $measure, ($metric === null) ? pg_site_metric_units() : $metric);
}

/**
 * A field's label with the unit its box takes: "Weight (kg)". Any other
 * field's label as it is.
 *
 * @param array     $field  ws_change_field()
 * @param bool|null $metric null for the site's choice, false for the unit the
 *                          record keeps
 * @return string
 */
function ws_change_measure_label($field, $metric = null)
{
    $measure = ws_change_measure($field);

    return (string) $field[2] . (($measure === '') ? '' : ' (' . pg_measure_unit_label($measure, ($metric === null) ? pg_site_metric_units() : $metric) . ')');
}

/**
 * A weight or size as a card prints it, in the site's Units with the unit.
 * Null for a value the field cannot hold.
 *
 * @param array     $field  ws_change_field(), a weight or size
 * @param mixed     $value  the stored figure, or one with its unit
 * @param bool|null $metric null for the site's choice
 * @return string|null
 */
function ws_change_measure_show($field, $value, $metric = null)
{
    $held = ws_change_value($field, $value);

    return (($held === null) || ($held === '')) ? null : pg_measure_text($held, ws_change_measure($field), ($metric === null) ? pg_site_metric_units() : $metric);
}

/**
 * The rows of a bulk card with the unit beside a figure that has none; the
 * rows of any other field as they are.
 *
 * @param string  $type
 * @param string  $name the field
 * @param array[] $rows label, from, to
 * @return array[]
 */
function ws_change_measure_rows($type, $name, $rows)
{
    $field = ws_change_field(ws_change_types()[$type] ?? array(), (string) $name);

    if (ws_change_measure($field) === '') {
        return $rows;
    }

    foreach ($rows as $index => $row) {
        foreach (array('from', 'to') as $side) {
            if (is_numeric($row[$side] ?? null)) {
                $rows[$index][$side] = ws_change_show($type, $name, $row[$side], 80);
            }
        }
    }

    return $rows;
}

/**
 * What an assistant is told beside the name of a weight or size field.
 *
 * @param string    $measure ws_change_measure()
 * @param bool|null $metric  null for the site's choice
 * @return string
 */
function ws_change_measure_guide($measure, $metric = null)
{
    $metric = ($metric === null) ? pg_site_metric_units() : $metric;

    return ($measure === 'weight')
        ? ' (the figure with its unit as the person gave it, such as "300 g", "0.3 kg" or "0.5 lb"; the site shows ' . ($metric ? 'kg' : 'lb') . ', read_record gives pounds)'
        : ' (the figure with its unit, such as "30 cm" or "12 in"; the site shows ' . ($metric ? 'cm' : 'in') . ', read_record gives inches)';
}

/**
 * Why an assistant of the site must propose a weight or size again: a bare
 * figure, which may be in any unit. '' when every one names its unit (or is
 * zero or empty).
 *
 * @param array|null $kind   a kind of ws_change_types()
 * @param mixed      $values field => value
 * @return string
 */
function ws_change_measures_unsaid($kind, $values)
{
    foreach ((is_array($values) && is_array($kind)) ? $values : array() as $name => $value) {
        $measure = ws_change_measure(ws_change_field($kind, (string) $name));

        if (($measure !== '') && is_scalar($value) && !is_bool($value) && preg_match('/[1-9]/', (string) $value) && preg_match('/^\s*[-+]?[\d.,]+\s*$/', (string) $value)) {
            return $name . ' takes the figure with its unit, such as ' . (($measure === 'weight') ? '"300 g", "0.3 kg" or "0.5 lb"' : '"30 cm" or "12 in"') . '. Give it again with the unit the person meant.';
        }
    }

    return '';
}

/**
 * ws_change_measures_unsaid() for a bulk change: its rows, its value or the
 * values of its records.
 *
 * @param array $bulk type, operation, field, value, values, rows
 * @return string
 */
function ws_change_measures_unsaid_bulk($bulk)
{
    $kind = ws_change_types()[(string) ($bulk['type'] ?? '')] ?? null;
    $field = trim((string) ($bulk['field'] ?? ''));
    $list = is_array($bulk['rows'] ?? null) ? $bulk['rows'] : array();

    if (in_array((string) ($bulk['operation'] ?? 'set'), array('set', 'add'), true) && isset($bulk['value'])) {
        $list[] = array($field => $bulk['value']);
    }

    $values = $bulk['values'] ?? array();
    $values = is_string($values) ? json_decode($values, true) : $values;

    foreach (is_array($values) ? $values : array() as $value) {
        $list[] = array($field => $value);
    }

    foreach ($list as $row) {
        $unsaid = ws_change_measures_unsaid($kind, $row);

        if ($unsaid !== '') {
            return $unsaid;
        }
    }

    return '';
}
