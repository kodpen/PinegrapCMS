<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Weights and sizes in the panel: the site's Units choice (Site Settings ›
 * Ecommerce › Shipping, config.ecommerce_metric_units), the reader of a
 * typed decimal with either separator, and the conversion between the
 * stored pounds and inches (decimal(12,4) columns) and the kilograms and
 * centimetres a metric site shows and takes. Used by the product screen
 * (product_builder.php), the shipping containers' form and list, and the
 * Workspace's proposals (includes/workspace/change_measures.php), and the
 * products sheet, whose headings name the unit ("Weight (kg)").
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
 * Read a decimal quantity (weight, dimension) typed with either separator.
 *
 * Same problem as pg_pb_price_to_cents(): "0,5" cast straight to a number is
 * zero, so a half-kilo product was stored weightless while its price on the
 * same form parsed fine. The rule differs in one respect: the last separator
 * is always the decimal point, whatever follows it, because dimensions are
 * routinely given to three places ("0,125" kg) where a price never is.
 *
 *   12,5     -> 12.5       1,234.56 -> 1234.56
 *   12.5     -> 12.5       1.234,56 -> 1234.56
 *   0,125    -> 0.125      ""       -> 0.0
 *
 * @param string $value
 * @return float
 */
function pg_pb_decimal_from_input($value)
{
    $value = preg_replace('/[^0-9.,]/', '', trim((string) $value));

    if ($value === '') {
        return 0.0;
    }

    // The later of the two; strrpos() answers false for one not there, which
    // max() kept over a separator at position 0 (",5").
    $dot   = strrpos($value, '.');
    $comma = strrpos($value, ',');
    $pos   = ($dot === false) ? $comma : (($comma === false) ? $dot : max($dot, $comma));

    if ($pos === false) {
        return (float) $value;
    }

    $whole    = preg_replace('/[.,]/', '', substr($value, 0, $pos));
    $fraction = substr($value, $pos + 1);

    return (float) (($whole === '' ? '0' : $whole) . '.' . ($fraction === '' ? '0' : $fraction));
}

/**
 * The site's Units choice (Site Settings › Ecommerce › Shipping): true for
 * kilograms and centimetres, false for pounds and inches, which is also the
 * answer while the column is missing (before the upgrade). The panel boxes
 * that take a weight or a size show and take figures in these units; the
 * columns keep pounds and inches. Read once per request.
 *
 * @return bool
 */
function pg_site_metric_units()
{
    static $metric = null;

    if ($metric === null) {
        $metric = pg_schema_has('config', 'ecommerce_metric_units')
            && ((int) db_value("SELECT ecommerce_metric_units FROM config LIMIT 1") === 1);
    }

    return $metric;
}

/**
 * A weight or dimension typed on the product screen as its column stores
 * it: pounds and inches, converted from kilograms and centimetres on a site
 * whose Units choice is metric. The columns are decimal(12,4), so the
 * converted figure keeps four places: rounded to two, 0.11 kg was stored as
 * 0.24 lb and read back as 0.1089 kg.
 *
 * @param mixed  $value
 * @param string $field   'weight', 'length', 'width' or 'height'
 * @param bool   $metric  The figure is in kilograms or centimetres
 * @return float
 */
function pg_pb_measure_from_input($value, $field, $metric)
{
    $number = pg_pb_decimal_from_input(is_scalar($value) ? $value : '');

    if ($metric) {
        // Divided by the pound's and the inch's own definition: a rounded
        // reciprocal moves the last place of a figure in the millions.
        $number = round($number / (($field === 'weight') ? 0.45359237 : 2.54), 4);
    }

    return $number;
}

/**
 * A stored weight or dimension (pounds or inches) as the product screen's box
 * shows it in the site's units. Imperial is shown as stored. Metric is
 * converted and trimmed of trailing zeros: kilograms to four places,
 * centimetres to three, as much as four places of pounds and inches carry,
 * so a figure typed at that precision comes back as typed (33.3 cm is
 * stored as 13.1102 in, 33.2999 cm at four places). Pure.
 *
 * @param mixed  $stored
 * @param string $field   'weight', 'length', 'width' or 'height'
 * @param bool   $metric
 * @param int    $finer   places more than the box shows
 * @return string
 */
function pg_pb_measure_for_screen($stored, $field, $metric, $finer = 0)
{
    if (!$metric) {
        return (string) $stored;
    }

    $weight = ($field === 'weight');
    $places = ($weight ? 4 : 3) + (int) $finer;
    $number = round((float) $stored * ($weight ? 0.45359237 : 2.54), $places);
    $text   = rtrim(rtrim(number_format($number, $places, '.', ''), '0'), '.');

    return ($text === '' || $text === '-0') ? '0' : $text;
}

/**
 * Whether a typed weight or size still says what its box or cell opened
 * with. Compared as shown, never as converted: four places of pounds are
 * finer than four of kilograms, so 45.0000 lb is shown as 20.4117 kg and
 * would be read back as 45.0001 lb. Either decimal separator reads the same;
 * an emptied box is a change. Pure.
 *
 * @param mixed $typed
 * @param mixed $shown  the text the box or cell opened with
 * @return bool
 */
function pg_measure_unchanged($typed, $shown)
{
    if (!is_scalar($typed) || !is_scalar($shown)) {
        return false;
    }

    if (trim((string) $typed) === '') {
        return trim((string) $shown) === '';
    }

    return pg_pb_decimal_from_input($typed) === pg_pb_decimal_from_input($shown);
}

/**
 * Whether a posted weight or size box was left as it opened. The screen
 * posts the stored figure each box opened with (<field>_was) and the units
 * it was shown in (measures_metric_was), so neither the session, a change
 * made elsewhere meanwhile nor a changed Units choice alters the answer. A
 * box left blank over a stored zero is unchanged. False when the post does
 * not carry what the box opened with. Pure.
 *
 * @param array  $post
 * @param string $field   'weight', 'length', 'width' or 'height'
 * @return bool
 */
function pg_measure_posted_unchanged($post, $field)
{
    foreach (array($field, $field . '_was', 'measures_metric_was') as $key) {
        if (!isset($post[$key]) || !is_scalar($post[$key])) {
            return false;
        }
    }

    $was = trim((string) $post[$field . '_was']);

    if (($was === '') || ((string) $post['measures_metric_was'] === '')) {
        return false;
    }

    if ((trim((string) $post[$field]) === '') && (pg_pb_decimal_from_input($was) === 0.0)) {
        return true;
    }

    return pg_measure_unchanged(
        $post[$field],
        pg_pb_measure_for_screen($was, $field, (string) $post['measures_metric_was'] === '1'));
}

/**
 * Whether a posted screen's typed weight or size cannot be read: the site's
 * Units choice was changed after the screen was opened (measures_metric_was)
 * and one of the boxes no longer says what it opened with, so its figure was
 * typed under the other unit. Boxes nobody changed are no obstacle: they
 * keep what is stored. A box of a new record opened with zero. Pure.
 *
 * @param array $post
 * @param bool  $metric  The site's Units choice now
 * @return bool
 */
function pg_measure_units_changed($post, $metric)
{
    $opened = $post['measures_metric_was'] ?? null;

    if ((($opened !== '0') && ($opened !== '1')) || (($opened === '1') === (bool) $metric)) {
        return false;
    }

    foreach (array('weight', 'length', 'width', 'height') as $field) {
        if (isset($post[$field]) && !pg_measure_posted_unchanged($post + array($field . '_was' => '0'), $field)) {
            return true;
        }
    }

    return false;
}

/**
 * The unit printed beside a weight or size box: kg and cm read the same in
 * every language, lbs and in are translated.
 *
 * @param string $field   'weight', 'length', 'width' or 'height'
 * @param bool   $metric
 * @return string  Plain text
 */
function pg_measure_unit_label($field, $metric)
{
    if ($field === 'weight') {
        return $metric ? 'kg' : lang('lbs');
    }

    return $metric ? 'cm' : lang('in');
}

/**
 * A stored weight as a list cell shows it: in kilograms on a metric site
 * (pg_pb_measure_for_screen()), in pounds as stored otherwise, with its
 * unit; empty when none is set. Plain text.
 *
 * @param mixed $stored  products.weight, pounds
 * @param bool  $metric
 * @return string
 */
function pg_measure_weight_text($stored, $metric)
{
    if ((float) $stored <= 0) {
        return '';
    }

    return $metric
        ? pg_pb_measure_for_screen($stored, 'weight', true) . ' kg'
        : ((float) $stored + 0) . ' ' . lang('lb');
}

/**
 * A stored length, width and height as a list cell shows them: "30 x 20 x
 * 10.5 cm" on a metric site, each in inches (″) as stored otherwise; empty
 * when no size is set. HTML.
 *
 * @param mixed $length  inches
 * @param mixed $width   inches
 * @param mixed $height  inches
 * @param bool  $metric
 * @return string
 */
function pg_measure_dimensions_text($length, $width, $height, $metric)
{
    $sizes = array('length' => $length, 'width' => $width, 'height' => $height);

    if (max(array_map('floatval', $sizes)) <= 0) {
        return '';
    }

    $shown = array();

    foreach ($sizes as $field => $size) {
        $shown[] = $metric ? pg_pb_measure_for_screen($size, $field, true) : ((float) $size + 0) . '&Prime;';
    }

    return implode(' x ', $shown) . ($metric ? ' cm' : '');
}

/**
 * A stored weight or size with its unit, in the figures the product screen's
 * box shows: "0.3 kg", "33.3 cm"; "0.6614 lbs", "13.1102 in". Zero is
 * written, as the box writes it. Plain text.
 *
 * @param mixed  $stored  pounds or inches
 * @param string $field   'weight', 'length', 'width' or 'height'
 * @param bool   $metric
 * @return string
 */
function pg_measure_text($stored, $field, $metric)
{
    return pg_pb_measure_for_screen($metric ? $stored : (float) $stored, $field, $metric) . ' ' . pg_measure_unit_label($field, $metric);
}

/**
 * The units a weight or a size may be written in, each with how many
 * kilograms, centimetres, pounds or inches it is: unit => array(factor,
 * metric). The panel's own labels are among them in the panel's language.
 *
 * @param string $field  'weight', 'length', 'width' or 'height'
 * @return array
 */
function pg_measure_units($field)
{
    if ($field === 'weight') {
        $units = array(
            array(0.000001, true, array('mg', 'milligram', 'milligrams')),
            array(0.001, true, array('g', 'gr', 'gram', 'grams')),
            array(1, true, array('kg', 'kgs', 'kilo', 'kilos', 'kilogram', 'kilograms')),
            array(0.0625, false, array('oz', 'ounce', 'ounces')),
            array(1, false, array('lb', 'lbs', 'pound', 'pounds', mb_strtolower(lang('lb')), mb_strtolower(lang('lbs')))),
        );
    } else {
        $units = array(
            array(0.1, true, array('mm', 'millimetre', 'millimetres', 'millimeter', 'millimeters')),
            array(1, true, array('cm', 'centimetre', 'centimetres', 'centimeter', 'centimeters')),
            array(100, true, array('m', 'metre', 'metres', 'meter', 'meters')),
            array(1, false, array('in', 'inch', 'inches', '"', '″', mb_strtolower(lang('in')))),
            array(12, false, array('ft', 'foot', 'feet')),
            array(36, false, array('yd', 'yard', 'yards')),
        );
    }

    $out = array();

    foreach ($units as $unit) {
        foreach ($unit[2] as $word) {
            // A label may end with a point ("pulg."), which the reader drops.
            $out += array(rtrim($word, '.') => array($unit[0], $unit[1]));
        }
    }

    return $out;
}

/**
 * A weight or a size written with its unit ("300 g", "0,3 kg", "12 in") as
 * its column stores it, pounds and inches to four places. Null for a text
 * that is no figure followed by a unit of the field: a bare figure among
 * them, whose unit only the caller knows. Either decimal separator is read;
 * thousands are not grouped.
 *
 * @param mixed  $value
 * @param string $field   'weight', 'length', 'width' or 'height'
 * @return float|null
 */
function pg_measure_with_unit($value, $field)
{
    if (!is_string($value) || !preg_match('/^(-?)(\d+(?:[.,]\d*)?|[.,]\d+)\s*([^\d\s.,-][^\d,]*)$/u', trim($value), $match)) {
        return null;
    }

    $stored = pg_measure_from_unit((float) str_replace(',', '.', $match[2]), $field, $match[3]);

    return ($stored === null) ? null : (($match[1] === '-') ? -1 : 1) * $stored;
}

/**
 * A figure in a named unit as its column stores it, pounds and inches to
 * four places; null for a unit the field is not measured in.
 *
 * @param float  $figure  zero or more
 * @param string $field   'weight', 'length', 'width' or 'height'
 * @param string $unit    a unit of pg_measure_units(), in any case
 * @return float|null
 */
function pg_measure_from_unit($figure, $field, $unit)
{
    $known = pg_measure_units($field)[pg_measure_unit_word($unit)] ?? null;

    if ($known === null) {
        return null;
    }

    // Ten places: a milligram is 0.000001 kg, and a float this small would
    // be written with an exponent.
    return round(pg_pb_measure_from_input(number_format((float) $figure * $known[0], 10, '.', ''), $field, $known[1]), 4);
}

/**
 * A unit as pg_measure_units() lists it: lower case, without a point at its
 * end ("KG", "lbs.").
 *
 * @param string $unit
 * @return string
 */
function pg_measure_unit_word($unit)
{
    return mb_strtolower(rtrim(trim((string) $unit), '.'));
}

/**
 * The unit a file is written in, by the same letters in every language: a
 * file exported in one panel language is imported in another.
 *
 * @param string $field   'weight', 'length', 'width' or 'height'
 * @param bool   $metric
 * @return string  kg, lb, cm or in
 */
function pg_measure_unit_code($field, $metric)
{
    return ($field === 'weight') ? ($metric ? 'kg' : 'lb') : ($metric ? 'cm' : 'in');
}

/**
 * A stored weight or size as a file gives it in the site's units: the
 * figure of the product screen, with one more place (five of a kilogram,
 * four of a centimetre) where that figure would come back as another stored
 * one. So every stored figure returns from the file to the last place, and
 * 1.25 kg is written 1.25. Empty for none. Pure.
 *
 * @param mixed  $stored  pounds or inches
 * @param string $field   'weight', 'length', 'width' or 'height'
 * @param bool   $metric
 * @return string
 */
function pg_measure_for_sheet($stored, $field, $metric)
{
    if (!$metric || ((string) $stored === '')) {
        return (string) $stored;
    }

    $shown = pg_pb_measure_for_screen($stored, $field, true);

    return (pg_pb_measure_from_input($shown, $field, true) === round((float) $stored, 4))
        ? $shown
        : pg_pb_measure_for_screen($stored, $field, true, 1);
}

/**
 * A heading that ends in a word in brackets as its two parts: "Weight (kg)"
 * is array('Weight', 'kg'). Null for any other. Pure.
 *
 * @param string $heading
 * @return array|null
 */
function pg_measure_heading_parts($heading)
{
    return preg_match('/^\s*(.*?)[\s_]*[(\[（][\s_]*(.*?)[\s_]*[)\]）]\s*$/us', (string) $heading, $match)
        ? array($match[1], $match[2])
        : null;
}

/**
 * The weight or size a file's heading names, and its unit: "Weight (kg)",
 * "WEIGHT ( KG )", "weight_kg" and "Weight kg" are weight in kg. The unit is
 * '' for a heading that names none ("Weight") and null for one in brackets
 * the field is not measured in ("Weight (stone)", "Length (kg)"). Null when
 * the heading is no weight or size, "weight_class" among them.
 *
 * @param string $heading
 * @return array|null array('field' => ..., 'unit' => ...)
 */
function pg_measure_heading($heading)
{
    $fields = array('weight', 'length', 'width', 'height');
    $name = pg_import_heading($heading);

    if (in_array($name, $fields, true)) {
        return array('field' => $name, 'unit' => '');
    }

    $parts = pg_measure_heading_parts($heading);

    if ($parts !== null) {
        $field = pg_import_heading($parts[0]);
        $unit = pg_measure_unit_word($parts[1]);

        return in_array($field, $fields, true)
            ? array('field' => $field, 'unit' => isset(pg_measure_units($field)[$unit]) ? $unit : null)
            : null;
    }

    if (preg_match('/^(weight|length|width|height)_(.+)$/us', $name, $match)) {
        $unit = pg_measure_unit_word(str_replace('_', ' ', $match[2]));

        if (isset(pg_measure_units($match[1])[$unit])) {
            return array('field' => $match[1], 'unit' => $unit);
        }
    }

    return null;
}
