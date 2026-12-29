<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A product's content and its price per kilo, litre, metre or piece
 * (2026.11.0, 11.0.453): products.content_amount and products.content_unit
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
 * The unit a person or a sheet means: the one listed, whatever its case, or
 * another way it is written in English or Turkish. Pure.
 *
 * @param mixed $unit
 * @return string|false '' for none, false for a unit no content is given in
 */
function pg_product_content_unit($unit)
{
    // "SANTİM" in small letters keeps a dot of its own over the i.
    $unit = rtrim(str_replace(array("\xcc\x87", '²', '³'), array('', '2', '3'), mb_strtolower(trim((string) $unit), 'UTF-8')), '. ');

    if (($unit === '') || isset(pg_product_content_units()[$unit])) {
        return $unit;
    }

    foreach (array(
        'mg'    => array('milligram', 'milligrams', 'miligram'),
        'g'     => array('gr', 'gram', 'grams', 'gramme', 'grammes'),
        'kg'    => array('kgs', 'kilo', 'kilos', 'kilogram', 'kilograms'),
        'ml'    => array('millilitre', 'millilitres', 'milliliter', 'milliliters', 'mililitre'),
        'cl'    => array('centilitre', 'centilitres', 'centiliter', 'centiliters', 'santilitre'),
        'l'     => array('lt', 'ltr', 'litre', 'litres', 'liter', 'liters'),
        'cm'    => array('centimetre', 'centimetres', 'centimeter', 'centimeters', 'santimetre', 'santim'),
        'm'     => array('mt', 'metre', 'metres', 'meter', 'meters'),
        'm2'    => array('sqm', 'metrekare'),
        'm3'    => array('cbm', 'metreküp'),
        'piece' => array('pieces', 'pc', 'pcs', 'adet', 'ad', 'tane'),
    ) as $listed => $written) {
        if (in_array($unit, $written, true)) {
            return $listed;
        }
    }

    return false;
}

/**
 * A content as people and sheets write one, ready to store: the amount and
 * its unit apart, or both in one text ("750 ml"). A single comma or point is
 * the decimal sign, as in a weight; of two different ones the last is, and
 * the other parts the thousands, as spaces do. pg_product_content_parse()
 * has the last word on both. Pure.
 *
 * @param mixed $amount
 * @param mixed $unit
 * @return array|null|false as pg_product_content_parse() answers
 */
function pg_product_content_read($amount, $unit = '')
{
    foreach (array($amount, $unit) as $value) {
        if (is_bool($value) || (($value !== null) && !is_scalar($value))) {
            return false;
        }
    }

    $amount = trim(str_replace(array("\xc2\xa0", "\xe2\x80\xaf"), ' ', (string) $amount));
    $unit = pg_product_content_unit($unit);

    if ($unit === false) {
        return false;
    }

    if ($amount === '') {
        return pg_product_content_parse('', $unit);
    }

    if (preg_match('/^((?:[0-9., ]*[0-9])(?:e[+-]?[0-9]{1,2})?) ?([^0-9., ].*)?$/iuD', $amount, $parts) !== 1) {
        return false;
    }

    $own = pg_product_content_unit($parts[2] ?? '');

    if (($own === false) || (($own !== '') && ($unit !== '') && ($own !== $unit))) {
        return false;
    }

    $number = $parts[1];

    // A sheet writes a very small or large figure with an exponent.
    if (stripos($number, 'e') !== false) {
        $number = is_numeric($number) ? sprintf('%.8F', (float) $number) : '';
    }

    $points = substr_count($number, '.');
    $commas = substr_count($number, ',');
    $at = ($points && $commas) ? max(strrpos($number, '.'), strrpos($number, ','))
        : (($points + $commas === 1) ? strpos($number, $points ? '.' : ',') : strlen($number));
    $whole = (string) substr($number, 0, $at);

    if (preg_match('/^(?:[0-9]*|[0-9]{1,3}([ .,])[0-9]{3}(?:\1[0-9]{3})*)$/D', $whole) !== 1) {
        return false;
    }

    $part = (string) substr($number, $at + 1);

    return pg_product_content_parse((preg_replace('/[^0-9]/', '', $whole) ?: '0') . (($part === '') ? '' : '.' . $part), ($unit !== '') ? $unit : $own);
}

/**
 * Both columns of a content, which are written together. Pure.
 *
 * @param array|null $content pg_product_content_parse()
 * @return array column => value, content_amount null for none
 */
function pg_product_content_columns($content)
{
    return array('content_amount' => $content ? $content['amount'] : null, 'content_unit' => $content ? $content['unit'] : '');
}

/**
 * The same as the SET list of an UPDATE. Pure.
 *
 * @param array $columns pg_product_content_columns()
 * @return string
 */
function pg_product_content_set_sql($columns)
{
    return 'content_amount = ' . (($columns['content_amount'] === null) ? 'NULL' : "'" . $columns['content_amount'] . "'") . ", content_unit = '" . $columns['content_unit'] . "'";
}

/**
 * A stored content in one text that is the same in every panel language and
 * that pg_product_content_read() reads back: "0.75 l", "6 piece". Pure.
 *
 * @param array $product content_amount, content_unit
 * @return string '' for none
 */
function pg_product_content_plain($product)
{
    $content = pg_product_content_parse($product['content_amount'] ?? null, $product['content_unit'] ?? null);

    return $content ? $content['amount'] . ' ' . $content['unit'] : '';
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
 * @param string     $none    filled with why there is none: content, kind (a
 *                            gift card or a donation), price, base, under or
 *                            over; '' when there is one
 * @return int|null hundredths
 */
function pg_unit_price($price, $product, $step, &$none = '')
{
    $none = '';
    $content = pg_product_content_parse($product['content_amount'] ?? null, $product['content_unit'] ?? null);

    if (!$content || !empty($product['gift_card']) || (($product['selection_type'] ?? '') === 'donation')) {
        $none = $content ? 'kind' : 'content';
        return null;
    }

    $price = (float) $price;
    $step = max(1, (int) $step);
    $parts = explode('.', $content['amount']);
    $amount = (float) ($parts[0] . str_pad($parts[1] ?? '', 4, '0'));
    $power = pg_product_content_units()[$content['unit']]['power'] + 4;

    if (($price < 1) || ($price > PG_UNIT_PRICE_MAX) || ($amount === (float) ('1' . str_repeat('0', $power)))) {
        $none = (($price < 1) || ($price > PG_UNIT_PRICE_MAX)) ? 'price' : 'base';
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
            $none = 'over';
            return null;
        }
    }

    if ($steps < 1) {
        $none = 'under';
        return null;
    }

    $unit_price = ($steps + ((($rest * 2) >= $divisor) ? 1 : 0)) * $step;

    $none = ($unit_price > PG_UNIT_PRICE_MAX) ? 'over' : '';

    return ($none !== '') ? null : (int) $unit_price;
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
 * Which of some products have a content. Products asked for before are not
 * read again, so a list asks for all of its products first
 * (pg_market_prices_read()) and each price then costs no query.
 *
 * @param array $ids      product ids
 * @param int   $order_id a cart whose products are read along; those of one
 *                        order are read once
 * @return array id => what pg_unit_price() reads, for those with a content
 */
function pg_unit_price_products($ids, $order_id = 0)
{
    static $known = array();
    static $orders = array();

    $order_id = (int) $order_id;

    if (($order_id > 0) && !isset($orders[$order_id]) && pg_product_content_ready()) {
        $orders[$order_id] = true;

        // A product deleted from the shop is known to have none.
        foreach ((array) db_items("SELECT DISTINCT order_items.product_id AS id, products.content_amount, products.content_unit, products.gift_card, products.selection_type
            FROM order_items LEFT JOIN products ON products.id = order_items.product_id
            WHERE order_items.order_id = '" . $order_id . "'") as $product) {
            $known[(int) $product['id']] = ($product['content_amount'] === null) ? null : $product;
        }
    }

    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $ids))));
    // Only the products asked for are looked at: a page that prices them one
    // by one comes here for each, with all of its products known by then.
    $missing = array_filter($ids, function ($id) use (&$known) {
        return !array_key_exists($id, $known);
    });

    if ($missing && pg_product_content_ready()) {
        $known += array_fill_keys($missing, null);

        foreach ((array) db_items("SELECT id, content_amount, content_unit, gift_card, selection_type
            FROM products WHERE id IN (" . implode(', ', $missing) . ") AND content_amount IS NOT NULL") as $product) {
            $known[(int) $product['id']] = $product;
        }
    }

    $found = array();

    foreach ($ids as $id) {
        if (!empty($known[$id])) {
            $found[$id] = $known[$id];
        }
    }

    return $found;
}

/**
 * The unit price of a price already in the currency it is shown in: that of
 * a market, of an order (pg_order_display()), or one converted before.
 *
 * @param int   $shown   the price as it is printed, in hundredths
 * @param array $product content_amount, content_unit, gift_card, selection_type
 * @return string HTML ("$359.60 / kg"), '' for none
 */
function pg_unit_price_written($shown, $product)
{
    $parts = pg_visitor_currency_parts();
    $code = ($parts['code'] !== '') ? $parts['code'] : (defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '');
    $price = pg_unit_price($shown, $product, pg_currency_minor_step($code));

    return ($price === null) ? ''
        : pg_unit_price_text(pg_format_money($price / 100, $parts['symbol'], h($parts['suffix']), $parts['code']), trim((string) $product['content_unit']));
}

/**
 * The unit price of a product at the price a page shows for it
 * (pg_product_price_shown()): outside a market that figure is converted to
 * the visitor's currency first, so the unit price is rounded once, from what
 * is printed.
 *
 * @param int       $product_id
 * @param int|float $minor      the price paid, never a struck or reference one
 * @return string HTML, '' for none
 */
function pg_unit_price_of($product_id, $minor)
{
    $product = pg_unit_price_products(array($product_id))[(int) $product_id] ?? null;

    if ($product === null) {
        return '';
    }

    if (!pg_market_pricing()) {
        $minor = round(pg_money_converted(pg_visitor_amount($minor / 100)) * 100);
    }

    return pg_unit_price_written((int) round($minor), $product);
}

/**
 * The line under a price. Its colour is the price's own, so it is read on
 * any background; its size and weight are its own, so a price set as a
 * heading does not make it one.
 *
 * @param string $text HTML (pg_unit_price_of())
 * @return string HTML, '' for none
 */
function pg_unit_price_markup($text)
{
    return ($text === '') ? ''
        : ' <small class="pg-unit-price" style="display: block; font-size: max(.8125rem, 13px); font-weight: 400; line-height: 1.4">' . $text . '</small>';
}

/**
 * pg_unit_price_of() as the line under the price.
 *
 * @param int       $product_id
 * @param int|float $minor
 * @return string HTML, '' for none
 */
function pg_unit_price_html($product_id, $minor)
{
    return pg_unit_price_markup(pg_unit_price_of($product_id, $minor));
}

/**
 * The line under the price of a line of the cart or of the express order.
 *
 * @param int       $order_id
 * @param int       $product_id
 * @param int|float $minor      what one of the line costs
 * @return string HTML, '' for none
 */
function pg_unit_price_cart_html($order_id, $product_id, $minor)
{
    pg_unit_price_products(array(), $order_id);

    return pg_unit_price_html($product_id, $minor);
}

/**
 * pg_unit_price_of() where the reader writes plain text and escapes it.
 *
 * @param int       $product_id
 * @param int|float $minor
 * @return string plain text, '' for none
 */
function pg_unit_price_line_text($product_id, $minor)
{
    return html_entity_decode(pg_unit_price_of($product_id, $minor), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/**
 * The designer's bindings of a product: its unit price and its content.
 *
 * @param int       $product_id
 * @param int|float $minor      the price paid, never a struck or reference one
 * @return array __unit_price, __content; plain text, '' for none
 */
function pg_unit_price_tokens($product_id, $minor)
{
    $product = pg_unit_price_products(array($product_id))[(int) $product_id] ?? array();
    $sold = empty($product['gift_card']) && (($product['selection_type'] ?? '') !== 'donation');

    return array(
        '__unit_price' => pg_unit_price_line_text($product_id, $minor),
        '__content'    => $sold ? pg_product_content_text($product) : '',
    );
}

/**
 * Whether a design writes the unit price itself, as text. A binding inside
 * an attribute (a title) is not read by everyone and does not count. Pure.
 *
 * @param string $design HTML whose tokens are not filled yet
 * @return bool
 */
function pg_unit_price_placed($design)
{
    return (strpos($design, '^^__unit_price') !== false)
        && (preg_match('/\^\^__unit_price(?![a-z0-9_])/', strip_tags($design)) === 1);
}

/**
 * The prices of a design without the line under them, where the design
 * writes the unit price itself: it stands on the page once. A value that
 * holds other products (a list of them) keeps their lines. Pure.
 *
 * @param string $design HTML whose tokens are not filled yet
 * @param array  $values token, or field of the variant script => value
 * @return array
 */
function pg_unit_price_once($design, $values)
{
    if (!pg_unit_price_placed($design)) {
        return $values;
    }

    foreach ($values as $token => $value) {
        if (is_string($value) && (strpos(ltrim($token, '_'), 'price_') === 0)) {
            $values[$token] = preg_replace('/ ?<small class="pg-unit-price"[^>]*>.*?<\/small>/s', '', $value);
        }
    }

    return $values;
}

/**
 * The lowest price of a group with one more product in it, or with the lowest
 * of a group below it. Several products at that price with different unit
 * prices, one without any among them, leave it unsaid. Pure.
 *
 * @param array|null $lowest price, text; null to start
 * @param int|null   $price  null adds nothing
 * @param string     $text   pg_unit_price_of() at that price
 * @return array|null price, text
 */
function pg_unit_price_lowest($lowest, $price, $text)
{
    if (($price === null) || (($lowest !== null) && ($price > $lowest['price']))) {
        return $lowest;
    }

    if (($lowest === null) || ($price < $lowest['price'])) {
        return array('price' => $price, 'text' => $text);
    }

    return array('price' => $price, 'text' => ($text === $lowest['text']) ? $text : '');
}

/**
 * A product's content as Google's unit_pricing_measure and
 * unit_pricing_base_measure, for a price at which the page tells a unit
 * price (pg_unit_price()); no other, so a feed and the page agree. Pure.
 *
 * Google reads two decimals. A figure with more goes in the next smaller
 * unit where that keeps it exact (0.125 kg as 125 g) and is rounded where it
 * does not; a rounded figure under one is not sent, as the price for the
 * base Google works out of it would be another than the page's.
 *
 * @param array      $product  content_amount, content_unit, gift_card, selection_type
 * @param int|string $price    the price paid, in hundredths
 * @param string     $currency its currency code
 * @return array|null value, unit, base_value, base_unit (texts); null for none
 */
function pg_unit_price_google($product, $price, $currency)
{
    if (pg_unit_price($price, $product, pg_currency_minor_step($currency)) === null) {
        return null;
    }

    $content = pg_product_content_parse($product['content_amount'], $product['content_unit']);
    $names = array('m2' => 'sqm', 'm3' => 'cbm', 'piece' => 'ct');
    // How many of the next smaller unit make one.
    $smaller = array('kg' => array('g', 1000), 'g' => array('mg', 1000), 'l' => array('ml', 1000), 'cl' => array('ml', 10), 'm' => array('cm', 100), 'm3' => array('l', 1000));

    $unit = $content['unit'];
    $base = pg_product_content_units()[$unit]['base'];
    $parts = explode('.', $content['amount']);
    // In ten-thousandths: whole numbers below 10^15, exact in a float.
    $amount = (float) ($parts[0] . str_pad($parts[1] ?? '', 4, '0'));

    if ((fmod($amount, 100) > 0) && isset($smaller[$unit]) && (fmod($amount * $smaller[$unit][1], 100) < 1)) {
        $amount *= $smaller[$unit][1];
        $unit = $smaller[$unit][0];
    }

    if ((fmod($amount, 100) > 0) && ($amount < 10000)) {
        return null;
    }

    $value = number_format(round($amount / 100) / 100, 2, '.', '');

    return array(
        'value'      => rtrim(rtrim($value, '0'), '.'),
        'unit'       => $names[$unit] ?? $unit,
        'base_value' => '1',
        'base_unit'  => $names[$base] ?? $base,
    );
}

/**
 * The contents of the products an RSS feed lists, read once for the feed;
 * none under the Structured data switch turned off.
 *
 * @param array $ids product ids
 * @return array pg_unit_price_products()
 */
function pg_unit_price_feed_products($ids)
{
    return pg_feed_structured_data_on() ? pg_unit_price_products($ids) : array();
}

/**
 * pg_unit_price_google() as the elements of a feed item.
 *
 * @param array|null $product  a row of pg_unit_price_feed_products()
 * @param int|string $price    the price paid, in hundredths
 * @param string     $currency
 * @return string XML, '' for none
 */
function pg_unit_price_google_xml($product, $price, $currency)
{
    $told = $product ? pg_unit_price_google($product, $price, $currency) : null;

    return ($told === null) ? ''
        : '<g:unit_pricing_measure>' . h($told['value'] . ' ' . $told['unit']) . '</g:unit_pricing_measure>'
            . '<g:unit_pricing_base_measure>' . h($told['base_value'] . ' ' . $told['base_unit']) . '</g:unit_pricing_base_measure>';
}

/**
 * An Offer of a Product block with its price as the price of a content: a
 * UnitPriceSpecification with the content and its base, in UN/CEFACT codes.
 * The offer's own price goes: Google reads that one first and passes the
 * specification over. Pure.
 *
 * @param array      $offer price, priceCurrency
 * @param array|null $told  pg_unit_price_google()
 * @return array
 */
function pg_unit_price_jsonld_offer($offer, $told)
{
    if (!$told || !isset($offer['price'], $offer['priceCurrency'])) {
        return $offer;
    }

    $codes = array('mg' => 'MGM', 'g' => 'GRM', 'kg' => 'KGM', 'ml' => 'MLT', 'cl' => 'CLT', 'l' => 'LTR',
        'cm' => 'CMT', 'm' => 'MTR', 'sqm' => 'MTK', 'cbm' => 'MTQ', 'ct' => 'C62');

    $offer['priceSpecification'] = array(
        '@type'             => 'UnitPriceSpecification',
        'price'             => $offer['price'],
        'priceCurrency'     => $offer['priceCurrency'],
        'referenceQuantity' => array(
            '@type'          => 'QuantitativeValue',
            'value'          => $told['value'],
            'unitCode'       => $codes[$told['unit']],
            'valueReference' => array(
                '@type'    => 'QuantitativeValue',
                'value'    => $told['base_value'],
                'unitCode' => $codes[$told['base_unit']],
            ),
        ),
    );

    unset($offer['price'], $offer['priceCurrency']);

    return $offer;
}

/**
 * The line under a product group's price: that of its cheapest product. Only
 * for a variant set, whose products are one article in several sizes; a
 * category's cheapest product says nothing of the others.
 *
 * @param array  $range        get_price_range()
 * @param string $display_type product_groups.display_type
 * @return string HTML, '' for none
 */
function pg_unit_price_range_html($range, $display_type)
{
    return ($display_type === 'select') ? pg_unit_price_markup($range['unit_price']['text'] ?? '') : '';
}

/**
 * A content as people read it: "250 g", "4,2 m²", "6 pieces".
 *
 * @param array|null $content pg_product_content_parse()
 * @return string plain text, '' for none
 */
function pg_product_content_figure($content)
{
    if (!$content) {
        return '';
    }

    $point = strpos($content['amount'], '.');
    $figure = pg_format_number($content['amount'], ($point === false) ? 0 : strlen($content['amount']) - $point - 1);
    $sign = pg_product_content_units()[$content['unit']]['sign'];

    return ($sign !== '') ? $figure . ' ' . $sign
        : lang(array('string' => '{var:1} piece{suffix:1}', 'vars' => $figure, 'suffix' => ($content['amount'] === '1') ? '' : 's'));
}

/**
 * What a product contains, in words: "Content: 250 g".
 *
 * @param array $product content_amount, content_unit
 * @return string plain text, '' for none
 */
function pg_product_content_text($product)
{
    $figure = pg_product_content_figure(pg_product_content_parse($product['content_amount'] ?? null, $product['content_unit'] ?? null));

    return ($figure === '') ? '' : lang(array('string' => 'Content: {var:1}', 'vars' => array($figure)));
}
