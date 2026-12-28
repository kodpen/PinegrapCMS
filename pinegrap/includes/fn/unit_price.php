<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A product's content and its price per kilo, litre, metre or piece
 * (2026.11.0, 11.0.451): products.content_amount and products.content_unit
 * hold what one of the product contains ("250 g", "0.75 l"), and the unit
 * price is the shown price for one base unit of it, as the price
 * indication rules ask beside a price (Directive 98/6/EC).
 *
 * products.weight is the gross shipping weight and is never read here.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The largest unit price told, in hundredths: what an INT price column holds. */
define('PG_UNIT_PRICE_MAX', 2147483647);

/**
 * Whether the upgrade has added both columns.
 *
 * @return bool
 */
function pg_product_content_ready()
{
    return pg_schema_has('products', 'content_amount') && pg_schema_has('products', 'content_unit');
}

/**
 * The units a content is given in, in the order a list offers them: the base
 * its price is told for, how many of the unit make one base as a power of
 * ten, and the sign it is written with.
 *
 * @return array unit => base, power, sign ('' where the unit is a word)
 */
function pg_product_content_units()
{
    return array(
        'mg'    => array('base' => 'kg', 'power' => 6, 'sign' => 'mg'),
        'g'     => array('base' => 'kg', 'power' => 3, 'sign' => 'g'),
        'kg'    => array('base' => 'kg', 'power' => 0, 'sign' => 'kg'),
        'ml'    => array('base' => 'l', 'power' => 3, 'sign' => 'ml'),
        'cl'    => array('base' => 'l', 'power' => 2, 'sign' => 'cl'),
        'l'     => array('base' => 'l', 'power' => 0, 'sign' => 'l'),
        'cm'    => array('base' => 'm', 'power' => 2, 'sign' => 'cm'),
        'm'     => array('base' => 'm', 'power' => 0, 'sign' => 'm'),
        'm2'    => array('base' => 'm2', 'power' => 0, 'sign' => 'm²'),
        'm3'    => array('base' => 'm3', 'power' => 0, 'sign' => 'm³'),
        'piece' => array('base' => 'piece', 'power' => 0, 'sign' => ''),
    );
}

/**
 * An amount and its unit made ready to store. The amount is a plain decimal
 * above zero with a full stop, at most eight digits before it and four after
 * it, as the column holds; the two go together or not at all. Pure.
 *
 * @param mixed $amount
 * @param mixed $unit
 * @return array|null|false amount (text without closing zeros) and unit;
 *                          null for no content, false for a refusal
 */
function pg_product_content_parse($amount, $unit)
{
    foreach (array($amount, $unit) as $value) {
        if (is_bool($value) || (($value !== null) && !is_scalar($value))) {
            return false;
        }
    }

    $amount = trim((string) $amount);
    $unit = trim((string) $unit);

    if (($amount === '') && ($unit === '')) {
        return null;
    }

    if (!isset(pg_product_content_units()[$unit])
        || (preg_match('/^0*([0-9]{1,8})(?:\.([0-9]{1,4})0*)?$/D', $amount, $digits) !== 1)) {
        return false;
    }

    $whole = ltrim($digits[1], '0');
    $part = rtrim($digits[2] ?? '', '0');

    if (($whole === '') && ($part === '')) {
        return false;
    }

    return array('amount' => (($whole === '') ? '0' : $whole) . (($part === '') ? '' : '.' . $part), 'unit' => $unit);
}

/**
 * A product's price for one kilo, litre, metre, square metre, cubic metre or
 * piece: price x base / content, rounded once, half away from zero, to the
 * currency's smallest unit. Pure.
 *
 * None without a content, where the content is the base itself, for a gift
 * card or a donation, where the exact figure is under one smallest unit and
 * where it is past PG_UNIT_PRICE_MAX.
 *
 * The base is a power of ten, so the division is written out digit by digit.
 * Every figure in it is a whole number below 10^15, which a float holds
 * exactly: price x base itself would pass a 64-bit integer.
 *
 * @param int|string $price   the shown price, in hundredths
 * @param array      $product content_amount, content_unit, gift_card, selection_type
 * @param int        $step    the smallest unit of the currency the price is
 *                            shown in (pg_currency_minor_step())
 * @return int|null hundredths
 */
function pg_unit_price($price, $product, $step)
{
    $content = pg_product_content_parse($product['content_amount'] ?? null, $product['content_unit'] ?? null);

    if (!$content || !empty($product['gift_card']) || (($product['selection_type'] ?? '') === 'donation')) {
        return null;
    }

    $price = (float) $price;
    $step = max(1, (int) $step);
    $parts = explode('.', $content['amount']);
    $amount = (float) ($parts[0] . str_pad($parts[1] ?? '', 4, '0'));
    $power = pg_product_content_units()[$content['unit']]['power'] + 4;

    if (($price < 1) || ($price > PG_UNIT_PRICE_MAX) || ($amount === (float) ('1' . str_repeat('0', $power)))) {
        return null;
    }

    $divisor = $amount * $step;
    $rest = fmod($price, $divisor);
    $steps = ($price - $rest) / $divisor;

    for ($digit = 0; $digit < $power; $digit++) {
        $next = $rest * 10;
        $rest = fmod($next, $divisor);
        $steps = ($steps * 10) + (($next - $rest) / $divisor);

        if (($steps * $step) > PG_UNIT_PRICE_MAX) {
            return null;
        }
    }

    if ($steps < 1) {
        return null;
    }

    $unit_price = ($steps + ((($rest * 2) >= $divisor) ? 1 : 0)) * $step;

    return ($unit_price > PG_UNIT_PRICE_MAX) ? null : (int) $unit_price;
}

/**
 * A unit price as it stands beside the price: "359.60 / kg".
 *
 * @param string $price the unit price as it is written; HTML stays HTML
 * @param string $unit  the unit of the content; the text names its base
 * @return string '' for an unknown unit
 */
function pg_unit_price_text($price, $unit)
{
    $units = pg_product_content_units();

    if (!isset($units[$unit])) {
        return '';
    }

    $sign = $units[$units[$unit]['base']]['sign'];

    return lang(array('string' => '{var:1} / {var:2}', 'vars' => array($price, ($sign === '') ? lang('piece') : $sign)));
}

/**
 * What a product contains, in words: "Content: 250 g".
 *
 * @param array $product content_amount, content_unit
 * @return string plain text, '' for none
 */
function pg_product_content_text($product)
{
    $content = pg_product_content_parse($product['content_amount'] ?? null, $product['content_unit'] ?? null);

    if (!$content) {
        return '';
    }

    $point = strpos($content['amount'], '.');
    $figure = pg_format_number($content['amount'], ($point === false) ? 0 : strlen($content['amount']) - $point - 1);
    $sign = pg_product_content_units()[$content['unit']]['sign'];

    return lang(array('string' => 'Content: {var:1}', 'vars' => array(($sign === '')
        ? lang(array('string' => '{var:1} piece{suffix:1}', 'vars' => $figure, 'suffix' => ($content['amount'] === '1') ? '' : 's'))
        : $figure . ' ' . $sign)));
}
