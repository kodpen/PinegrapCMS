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
 * Workspace's proposals (includes/workspace/change_measures.php).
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
        $number = round($number * (($field === 'weight') ? 2.20462262185 : 0.39370078740158), 4);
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
 * @return string
 */
function pg_pb_measure_for_screen($stored, $field, $metric)
{
    if (!$metric) {
        return (string) $stored;
    }

    $weight = ($field === 'weight');
    $number = round((float) $stored * ($weight ? 0.45359237 : 2.54), $weight ? 4 : 3);
    $text   = rtrim(rtrim(number_format($number, $weight ? 4 : 3, '.', ''), '0'), '.');

    return ($text === '' || $text === '-0') ? '0' : $text;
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

    $unit = pg_measure_units($field)[mb_strtolower(rtrim(trim($match[3]), '.'))] ?? null;

    if ($unit === null) {
        return null;
    }

    // Ten places: a milligram is 0.000001 kg, and a float this small would
    // be written with an exponent.
    $figure = number_format((float) str_replace(',', '.', $match[2]) * $unit[0], 10, '.', '');

    return (($match[1] === '-') ? -1 : 1) * round(pg_pb_measure_from_input($figure, $field, $unit[1]), 4);
}
