<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - money.
 *
 * Every multiplication and every rounding in the module happens here. Amounts
 * are whole kurus in integers, the way the rest of the software stores money;
 * rates are decimals because they are rates. Nothing in the module is allowed
 * to multiply an amount by a rate on its own - one rounding rule in one place
 * is what makes a ledger tie to the documents drawn from it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

// pg_currency_decimals() and pg_money_decimals(): how many decimals an amount
// prints in its currency.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_currency.php');

// The largest line amount in kurus (ten trillion in the main unit) and the
// bound on a line's quantity; erp_line_amount_fits() checks both. A quantity
// must stay below the bound: 99,999,999,999.9999 is the most the DECIMAL(15,4)
// quantity columns hold, and a larger one would be clipped when stored, so
// the issued invoice, worked out again from the stored lines, would differ.
if (!defined('ERP_MAX_LINE_AMOUNT')) {
    define('ERP_MAX_LINE_AMOUNT', 1000000000000000);
}
if (!defined('ERP_MAX_QUANTITY')) {
    define('ERP_MAX_QUANTITY', 100000000000);
}
// The largest exchange rate a document takes: nine whole digits, which the
// DECIMAL(18,8) rate columns hold.
if (!defined('ERP_MAX_EXCHANGE_RATE')) {
    define('ERP_MAX_EXCHANGE_RATE', 999999999.999999);
}
// The decimals an exchange rate keeps: the scale of the DECIMAL(18,8) rate
// columns, the same as currency_rates.rate and orders.charged_rate, so a weak
// currency against a strong home currency (IDR in USD, 0.00006130) keeps its
// digits from the feed to the document.
if (!defined('ERP_RATE_DECIMALS')) {
    define('ERP_RATE_DECIMALS', 8);
}
// The largest document total in kurus once converted into the home currency
// (ten quadrillion in the main unit): erp_to_base() casts the product of an
// amount and a rate, and a float past PHP_INT_MAX is not an integer.
if (!defined('ERP_MAX_BASE_AMOUNT')) {
    define('ERP_MAX_BASE_AMOUNT', 1000000000000000000);
}
// The most decimals a person types in an ERP unit price. The only place the
// limit is told in PHP; priceDecimals in erp_invoice_editor.js is held equal
// to it by a test.
if (!defined('ERP_PRICE_DECIMALS')) {
    define('ERP_PRICE_DECIMALS', 4);
}
// A price finer than a hundredth stays below this, in the main unit: its
// *_fine column counts millionths, and a BIGINT ends at 9.22 trillion units.
if (!defined('ERP_MAX_FINE_PRICE')) {
    define('ERP_MAX_FINE_PRICE', 9000000000000);
}

/**
 * Whether typed text is an amount and nothing else: an optional leading
 * minus, then digits with dots, commas or spaces between them ('-12,50',
 * '1.250,00', '1 250,00'). erp_kurus() drops whatever else is there, so a
 * screen that writes the amount asks this first: '12abc' would read 12,00
 * and '1e3' 13,00.
 *
 * @param string $text
 * @return bool
 */
function erp_amount_text_valid($text)
{
    return preg_match('/^-?[0-9]+([.,\s]+[0-9]+)*$/', trim(str_replace("\xC2\xA0", ' ', (string) $text))) === 1;
}

/**
 * Read an amount typed by an operator and return whole kurus.
 *
 * Accepts both separators in either role: 1.234,56 and 1,234.56 both mean the
 * same amount, and the last separator with two digits behind it is the decimal
 * one. Anything that is not a digit or a separator is dropped, so a pasted
 * currency symbol does not turn the figure into zero.
 *
 * A currency counted in thousandths writes three digits behind its decimal
 * mark (1.250), so there the site's own mark decides, as pg_parse_amount()
 * reads it. Any other figure with three or more digits behind a mark that
 * cannot group thousands (0.085, 12.3456, 1234.567) has decimals too, never
 * 85.00. A third decimal other than 0 is dropped here: the caller asks
 * pg_money_fraction_refusal() or erp_price_decimals_refusal() with the typed
 * text first.
 *
 * @param string|int|float $value
 * @param string|null      $currency  the amount's currency; null for the base
 * @return int|float  Kurus, negative when the input carried a minus sign; a
 *                    float only for a figure of more than 16 whole digits
 */
function erp_kurus($value, $currency = null)
{
    $raw = trim((string) $value);

    if ($raw === '') {
        return 0;
    }

    $negative = (strpos($raw, '-') !== false);
    $digits = preg_replace('/[^0-9.,]/', '', $raw);

    if ($digits === '') {
        return 0;
    }

    $thousandths = pg_currency_thousandths(($currency === null) ? (defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '') : $currency);

    if (!$thousandths && erp_amount_long_fraction($digits)) {
        $thousandths = true;
    }

    if ($thousandths) {
        $digits = pg_amount_typed_figure($digits);
    }

    $last_dot = strrpos($digits, '.');
    $last_comma = strrpos($digits, ',');
    $separator = '';

    if (($last_dot !== false) || ($last_comma !== false)) {
        $position = max(($last_dot === false) ? -1 : $last_dot, ($last_comma === false) ? -1 : $last_comma);
        // Two digits behind the last separator makes it the decimal point.
        // Three makes it a thousands separator, which is why 1.234 is one
        // thousand two hundred and thirty four and not one and a bit.
        if ($thousandths || ((strlen($digits) - $position - 1) <= 2)) {
            $separator = substr($digits, $position, 1);
        }
    }

    if ($separator === '') {
        $whole = preg_replace('/[^0-9]/', '', $digits);
        $fraction = '';
    } else {
        $parts = explode($separator, $digits);
        $fraction = array_pop($parts);
        $whole = preg_replace('/[^0-9]/', '', implode('', $parts));
        $fraction = preg_replace('/[^0-9]/', '', $fraction);
    }

    $fraction = substr(str_pad($fraction, 2, '0'), 0, 2);
    $whole = ltrim($whole, '0');

    // More whole digits than an integer of kurus holds: the figure is read
    // as the float it is, for the caller's own cap to refuse, instead of
    // being cast to an int it does not fit.
    if (strlen($whole) > 16) {
        $kurus = ((float) $whole * 100) + (int) $fraction;

        return $negative ? -$kurus : $kurus;
    }

    $kurus = ((int) $whole * 100) + (int) $fraction;

    return $negative ? -$kurus : $kurus;
}

/**
 * How many characters a box for a whole amount holds: ERP_MAX_LINE_AMOUNT
 * with a sign, both decimals and a thousands mark every three digits. A box of
 * fifteen cut 1.250.000.000,35 to 1.250.000.000,3 while it was typed. Pure.
 *
 * @return int
 */
function erp_amount_box_width()
{
    return strlen('-' . number_format(ERP_MAX_LINE_AMOUNT / 100, 2, ',', '.'));
}

/**
 * Why a typed amount is not booked: one past ERP_MAX_LINE_AMOUNT, either way.
 * erp_kurus() returns a float for more digits than an integer holds, and
 * an (int) cast of it is some other figure. '' when the amount fits. Plain
 * text. Pure.
 *
 * @param int|float $kurus  What erp_kurus() read
 * @return string
 */
function erp_amount_too_large_refusal($kurus)
{
    return (abs((float) $kurus) > ERP_MAX_LINE_AMOUNT) ? lang('The amount is too large.') : '';
}

/**
 * Whether three or more digits stand behind the last mark of a figure and
 * that mark is not the lone one of a figure such as 1.234, which groups
 * thousands. pg_amount_typed_figure() tells such a figure's decimals from
 * repeated groups (1,234,567). Pure.
 *
 * @param string $digits  Digits, dots and commas alone
 * @return bool
 */
function erp_amount_long_fraction($digits)
{
    return (preg_match('/[.,][0-9]{3,}$/D', $digits) === 1) && (preg_match('/^[1-9][0-9]{0,2}[.,][0-9]{3}$/D', $digits) !== 1);
}

/**
 * Why a typed price cannot be kept: prices are stored in hundredths, and a
 * price such as 0.085 a word would lose its last digit. A lone mark that can
 * group thousands (1.085) does, as erp_kurus() reads it, and is not refused.
 * '' when nothing is lost. Plain text.
 *
 * A box whose price is kept in two columns (erp_price_pair()) passes
 * ERP_PRICE_DECIMALS and reads the text with erp_price_typed(); a currency
 * counted in thousandths has no limit of its own there.
 *
 * @param string $label     The box's name, for the start of the sentence
 * @param mixed  $typed     The text of the box
 * @param string $currency  The price's currency
 * @param bool   $per_line  Whether a quantity stands beside the price, which
 *                          a price per 100 or 1,000 can be paired with
 * @param int    $decimals  The most decimals the price can have
 * @return string
 */
function erp_price_decimals_refusal($label, $typed, $currency, $per_line = false, $decimals = 2)
{
    if ($decimals > 2) {
        $parts = explode('.', erp_price_typed_figure($typed));
        $fraction = rtrim($parts[1] ?? '', '0');

        if (strlen($fraction) <= $decimals) {
            return '';
        }

        $vars = array($label, $parts[0] . pg_number_separators()['decimal'] . $fraction, (int) $decimals);

        return $per_line
            ? lang(array('string' => '{var:1}: {var:2} has more than {var:3} decimals. Enter the price of 100 or 1,000 and divide the quantity by it.', 'vars' => $vars))
            : lang(array('string' => '{var:1}: {var:2} has more than {var:3} decimals.', 'vars' => $vars));
    }

    if (pg_currency_thousandths($currency)) {
        return pg_money_thousandth_refusal($label, $typed, $currency);
    }

    $digits = preg_replace('/[^0-9.,]/', '', is_scalar($typed) ? (string) $typed : '');
    $parts = explode('.', pg_amount_typed_figure($digits));
    $fraction = rtrim($parts[1] ?? '', '0');

    if (!erp_amount_long_fraction($digits) || (strlen($fraction) <= 2)) {
        return '';
    }

    $figure = $parts[0] . pg_number_separators()['decimal'] . $fraction;

    return $per_line
        ? lang(array('string' => '{var:1}: {var:2} has more than two decimals. Enter the price of 100 or 1,000 and divide the quantity by it.', 'vars' => array($label, $figure)))
        : lang(array('string' => '{var:1}: {var:2} has more than two decimals.', 'vars' => array($label, $figure)));
}

/**
 * Whether the store's country writes a decimal comma (1,5) rather than a
 * decimal point (1.5). Most of continental Europe, Turkey and South America
 * use the comma; the English-speaking world, most of Asia and Mexico the
 * point. The ERP prints its own figures with a point either way; this only
 * settles how a typed figure with one comma is read.
 *
 * @return bool
 */
function erp_decimal_comma()
{
    static $comma = null;

    if ($comma === null) {
        $point = array('US', 'GB', 'IE', 'CA', 'AU', 'NZ', 'IN', 'PK', 'BD', 'LK', 'NP', 'CN', 'HK', 'MO', 'TW',
            'JP', 'KR', 'SG', 'MY', 'PH', 'TH', 'MX', 'GT', 'HN', 'SV', 'NI', 'PA', 'DO', 'PR', 'IL', 'SA', 'AE',
            'QA', 'KW', 'BH', 'OM', 'JO', 'EG', 'NG', 'KE', 'GH', 'UG', 'TZ', 'ZW', 'BW', 'MT', 'CH', 'LI');
        $country = function_exists('erp_account_country') ? erp_account_country('') : '';
        $comma = !in_array($country, $point, true);
    }

    return $comma;
}

/**
 * The column separator of the CSV files the ERP writes: a semicolon where the
 * comma is the decimal separator (the way a spreadsheet saved in Turkey or
 * Germany writes CSV), a comma where it is not. Imports detect it by
 * themselves, so either reads back.
 *
 * @return string
 */
function erp_csv_delimiter()
{
    return erp_decimal_comma() ? ';' : ',';
}

/**
 * Whether a typed quantity or rate is a number the readers may take.
 *
 * erp_quantity_in() and erp_fx_rate_in() drop every character that is not a
 * digit or a separator, so -3 read as 3 and 2O (a letter O) as 2. A box
 * that must hold a plain amount asks this first and refuses anything else.
 * Spaces and a trailing percent sign are allowed; an empty box is too.
 *
 * @param mixed $value
 * @return bool
 */
function erp_typed_number_ok($value)
{
    if (is_int($value) || is_float($value)) {
        return $value >= 0;
    }

    if (!is_string($value)) {
        return false;
    }

    $raw = preg_replace('/[\s\x{00A0}\x{202F}]+/u', '', $value);

    if (($raw === null) || ($raw === '')) {
        return true;
    }

    return (bool) preg_match('/^(?=.*[0-9])[0-9.,]+%?$/', $raw);
}

/**
 * Whether a typed unit price reads as a figure.
 *
 * erp_kurus() drops everything but digits and separators, so 'abc' would
 * save as 0 and '12abc' as 12. A price is digits and separators with an
 * optional minus sign (refused later as negative, with its own message) and
 * at most one currency sign or upper-case code (TL, TRY) before or after
 * it, as a pasted amount carries. Empty is fine: the line checks decide
 * about it.
 *
 * @param mixed $value
 * @return bool
 */
function erp_typed_price_ok($value)
{
    if (is_int($value) || is_float($value)) {
        return true;
    }

    if (!is_string($value)) {
        return false;
    }

    $raw = preg_replace('/[\s\x{00A0}\x{202F}]+/u', '', $value);

    if (($raw === null) || ($raw === '')) {
        return true;
    }

    $raw = preg_replace('/^(?:\p{Sc}|[A-Z]{2,3})|(?:\p{Sc}|[A-Z]{2,3})$/u', '', $raw);

    return ($raw !== null) && (bool) preg_match('/^-?(?=.*[0-9])[0-9.,]+$/', $raw);
}

/**
 * Read a quantity typed by an operator: a decimal with up to four places.
 *
 * Both separators are accepted. When both appear, the last is the decimal
 * one and the others group thousands (1.234,5 and 1,234.5). A separator that
 * appears more than once groups (1,000,000). A single point is a decimal
 * point: it is what the ERP writes back into its own fields. A single comma
 * with three digits behind it is the one case that reads two ways - 1,500 is
 * one and a half in Istanbul and fifteen hundred in Chicago - and the store's
 * country decides (erp_decimal_comma()). It groups only behind one to three
 * digits that do not start with a zero: 0,385 is a weight everywhere.
 *
 * @param string|int|float $value
 * @return float  Never negative
 */
function erp_quantity_in($value)
{
    $raw = preg_replace('/[^0-9.,]/', '', (string) $value);

    if ($raw === '') {
        return 0.0;
    }

    $dots = substr_count($raw, '.');
    $commas = substr_count($raw, ',');
    $decimal = '';

    if (($dots > 0) && ($commas > 0)) {
        $decimal = (strrpos($raw, '.') > strrpos($raw, ',')) ? '.' : ',';
    } elseif ($dots === 1) {
        $decimal = '.';
    } elseif ($commas === 1) {
        $decimal = (preg_match('/^[1-9]\d{0,2},\d{3}$/D', $raw) && !erp_decimal_comma()) ? '' : ',';
    }

    if ($decimal === '') {
        return (float) preg_replace('/[^0-9]/', '', $raw);
    }

    $position = strrpos($raw, $decimal);
    $whole = preg_replace('/[^0-9]/', '', substr($raw, 0, $position));
    $fraction = preg_replace('/[^0-9]/', '', substr($raw, $position + 1));

    return (float) (($whole !== '' ? $whole : '0') . '.' . ($fraction !== '' ? $fraction : '0'));
}

/**
 * A quantity for the screen, written like the ERP's amounts: a point for the
 * decimals, commas between thousands, no trailing zeros (1,250.5).
 *
 * @param float|string $quantity
 * @return string
 */
function erp_quantity_text($quantity)
{
    $separators = erp_number_separators();
    $text = rtrim(rtrim(number_format((float) $quantity, 4, $separators['decimal'], $separators['thousands']), '0'), $separators['decimal']);

    return ($text === '' || $text === '-0') ? '0' : $text;
}

/**
 * A line's quantity with its unit's name beside it ("1.62 kilogram"), escaped
 * for a panel screen; the quantity alone for a line without a unit.
 *
 * @param float|string $quantity
 * @param string       $unit_code  UN/ECE Recommendation 20 code
 * @return string  HTML
 */
function erp_quantity_unit_html($quantity, $unit_code)
{
    $unit_code = trim((string) $unit_code);

    return h(erp_quantity_text($quantity))
        . (($unit_code !== '') ? ' <span class="fg-secondary">' . h(erp_waybill_unit_label($unit_code)) . '</span>' : '');
}

/**
 * A decimal written as a document wrote it (a UBL unit price such as
 * "1250.50" or "0.123456") for the screen, in the panel's number format,
 * with as many decimals as the value carries and trailing zeros dropped:
 * 1.250,5 in Turkish, 1,250.5 in English. A value that is not a plain
 * decimal is returned as it is.
 *
 * @param string|int|float $value
 * @param array|null       $separators  erp_number_separators() when null
 * @param int              $least       decimals written at least, with zeros
 * @return string
 */
function erp_decimal_text($value, $separators = null, $least = 0)
{
    $value = trim((string) $value);

    if (!preg_match('/^(-?)(\d+)(?:\.(\d*))?$/', $value, $match)) {
        return $value;
    }

    $separators = is_array($separators) ? $separators : erp_number_separators();
    $whole = ltrim($match[2], '0');
    $whole = ($whole === '') ? '0' : $whole;
    // Groups of three from the right, each turned back the right way before
    // the mark goes between them: reversing the joined string also reversed
    // the bytes of a mark such as the no-break space, which left invalid
    // UTF-8 that h() prints as nothing.
    $whole = implode($separators['thousands'], array_map('strrev', array_reverse(str_split(strrev($whole), 3))));
    $fraction = rtrim($match[3] ?? '', '0');
    $nothing = ($whole === '0') && ($fraction === '');
    $fraction = str_pad($fraction, (int) $least, '0');
    $text = $whole . (($fraction !== '') ? ($separators['decimal'] . $fraction) : '');

    return (($match[1] === '-') && !$nothing) ? ('-' . $text) : $text;
}

/**
 * A decimal as a whole number of its smallest unit at the given places
 * (1.15 at four places is 11500), half away from zero.
 *
 * The rounding is done on the decimal digits the number is written with -
 * sprintf() writes the same digits as JavaScript's toFixed() - and not on a
 * product of floats: 1.15 * 10000 is 11499.999... in binary, and how round()
 * treats that has changed between PHP versions. The invoice editor applies
 * the same rule (decimalUnits(), assets/js/erp_invoice_editor.js).
 *
 * The units are a whole number held in a float: a float is exact up to 2^53,
 * far above the 999999999999999 units a DECIMAL(15,4) quantity can hold,
 * while an int stops at PHP_INT_MAX, which on a 32-bit build is 214748.3647
 * at four places.
 *
 * @param float|int|string $value
 * @param int              $places  0 to 10
 * @return float
 */
function erp_decimal_units($value, $places)
{
    $value = (float) $value;
    $places = max(0, min(10, (int) $places));
    $parts = explode('.', sprintf('%.10F', abs($value)));
    $units = (float) ($parts[0] . substr($parts[1], 0, $places));

    if ((int) substr($parts[1], $places, 1) >= 5) {
        $units += 1;
    }

    // A negative value that rounds to nothing is 0.0, not -0.0.
    return (($value < 0) && ($units > 0)) ? -$units : $units;
}

/**
 * A quantity at the four places it is stored with (DECIMAL(15,4)).
 *
 * A line is priced with the quantity it is saved with, so the draft, the
 * preview and the issued invoice, which is worked out again from the stored
 * lines, all come to the same amount.
 *
 * @param float|int|string $quantity
 * @return float
 */
function erp_quantity_round($quantity)
{
    return erp_decimal_units($quantity, 4) / 10000.0;
}

/**
 * The separators figures are written with on screen and on documents, by the
 * panel language: 1.234,56 in Turkish, German, Spanish and the like; 1 234,56
 * in French, Russian and the Nordic languages; 1,234.56 in English and the
 * rest. Only what is shown follows it - typed figures are read with either
 * separator (erp_kurus(), erp_quantity_in()), files and the API keep their
 * own fixed formats.
 *
 * @return array ['decimal' => string, 'thousands' => string]
 */
function erp_number_separators()
{
    // The storefront and the rest of the panel follow the same rule, read
    // from the language file (pg_number_separators(), ecommerce.php).
    if (function_exists('pg_number_separators')) {
        return pg_number_separators();
    }

    static $separators = null;

    if ($separators === null) {
        $language = defined('SOFTWARE_LANGUAGE') ? strtolower(substr((string) SOFTWARE_LANGUAGE, 0, 2)) : 'en';
        $dot_group = array('tr', 'de', 'es', 'it', 'pt', 'nl', 'id', 'da', 'ro', 'hr', 'sl', 'sr', 'el', 'az', 'ca', 'is');
        $space_group = array('fr', 'ru', 'pl', 'cs', 'sk', 'uk', 'bg', 'hu', 'sv', 'fi', 'nb', 'no', 'et', 'lt', 'lv', 'kk');

        if (in_array($language, $dot_group, true)) {
            $separators = array('decimal' => ',', 'thousands' => '.');
        } elseif (in_array($language, $space_group, true)) {
            // A no-break space, so a figure never wraps at its grouping.
            $separators = array('decimal' => ',', 'thousands' => "\u{00A0}");
        } else {
            $separators = array('decimal' => '.', 'thousands' => ',');
        }
    }

    return $separators;
}

/**
 * A percentage for the screen and the documents, the way the language being
 * written (pg_page_language()) writes it: %20 in Turkish, 20% in English and most other languages. Up to
 * three decimals, trailing zeros dropped.
 *
 * @param float|string $rate
 * @return string
 */
function erp_percent_text($rate)
{
    $separators = erp_number_separators();
    $number = rtrim(rtrim(number_format((float) $rate, 3, $separators['decimal'], ''), '0'), $separators['decimal']);
    // The language the words around it are in: a customer's page may be in
    // another one than the panel's.
    $language = function_exists('pg_page_language') ? strtolower(substr(pg_page_language(), 0, 2)) : 'en';

    return ($language === 'tr') ? ('%' . $number) : ($number . '%');
}

/**
 * An amount times a decimal held as whole units of 1/$scale, rounded half
 * away from zero: $amount x $units / $scale, in whole numbers only.
 *
 * A product of floats lands a hair beside a half (1310 * 1.15 is
 * 1506.4999...), and round() treats that differently on PHP 8.3 and on 8.4
 * and later, as JavaScript's Math.round() does. Both factors are split at
 * the scale, so no partial product outgrows an integer while the result
 * fits, and the only division is of a remainder below the scale squared.
 * The invoice editor works the same way (multiplyUnits(),
 * assets/js/erp_invoice_editor.js), where every step also stays within the
 * integers a JavaScript number holds exactly.
 *
 * On a 32-bit build the remainder product reaches the scale squared (10^10
 * for a rate) and the units of a quantity past 214,748.3647 are already a
 * float (erp_decimal_units()), so there the same steps run on floats, which
 * hold every whole number below 2^53 exactly: fmod() of whole floats and the
 * division of a multiple of the scale have no rounding error.
 *
 * @param int|float $amount  A whole number
 * @param int|float $units   A whole number
 * @param int       $scale   10000 for four places, 100000 for a percentage with three
 * @return int|float  An int; a float only on a 32-bit build, for a result past PHP_INT_MAX
 */
function erp_multiply_units($amount, $units, $scale)
{
    $amount = is_int($amount) ? $amount : (float) $amount;
    $units = is_int($units) ? $units : (float) $units;
    $scale = max(1, (int) $scale);
    $negative = (($amount < 0) xor ($units < 0));

    $amount = abs($amount);
    $units = abs($units);

    // Whole units held in a float (erp_decimal_units()) take the integer
    // steps when they fit a 64-bit int.
    if ((PHP_INT_SIZE >= 8) && is_float($amount) && ($amount < PHP_INT_MAX)) {
        $amount = (int) $amount;
    }

    if ((PHP_INT_SIZE >= 8) && is_float($units) && ($units < PHP_INT_MAX)) {
        $units = (int) $units;
    }

    if (is_int($amount) && is_int($units) && (PHP_INT_SIZE >= 8)) {
        $amount_rest = $amount % $scale;
        $amount_whole = intdiv($amount, $scale);
        $units_rest = $units % $scale;
        $units_whole = intdiv($units, $scale);
        $rest = $amount_rest * $units_rest;
        $rest_rest = $rest % $scale;

        $result = ($amount_whole * $units_whole * $scale) + ($amount_whole * $units_rest)
            + ($amount_rest * $units_whole) + intdiv($rest, $scale);
    } else {
        $amount = (float) $amount;
        $units = (float) $units;
        $amount_rest = fmod($amount, $scale);
        $amount_whole = ($amount - $amount_rest) / $scale;
        $units_rest = fmod($units, $scale);
        $units_whole = ($units - $units_rest) / $scale;
        $rest = $amount_rest * $units_rest;
        $rest_rest = fmod($rest, $scale);

        $result = ($amount_whole * $units_whole * $scale) + ($amount_whole * $units_rest)
            + ($amount_rest * $units_whole) + (($rest - $rest_rest) / $scale);
    }

    if (($rest_rest * 2) >= $scale) {
        $result += 1;
    }

    if (is_float($result) && ($result < PHP_INT_MAX)) {
        $result = (int) $result;
    }

    return ($negative && ($result > 0)) ? -$result : $result;
}

/**
 * Apply a percentage to an amount.
 *
 * The module's only multiplication of money by a rate. The rate is taken at
 * the three places the rate columns keep, and the result rounds half away
 * from zero on the exact product (erp_multiply_units()): 4.35% of 30.00 is
 * 1.305, so 1.31, on every PHP version and in the invoice editor.
 *
 * @param int   $kurus
 * @param float $rate   Percentage, e.g. 20 for 20%
 * @return int|float  Kurus; a float only on a 32-bit build, past PHP_INT_MAX
 */
function erp_apply_rate($kurus, $rate)
{
    return erp_multiply_units((int) $kurus, erp_decimal_units($rate, 3), 100000);
}

/**
 * The smallest whole amount at or above a worked-out one, such as the lowest
 * price that covers a cost. The amount is first rounded to six places, so a
 * division that lands a hair above a whole kurus (100 / 0.1) is not pushed to
 * the next one.
 *
 * @param float $value  Kurus, with a fraction
 * @return int
 */
function erp_kurus_up($value)
{
    return (int) ceil(round((float) $value, 6));
}

/**
 * Take the tax out of an amount that already includes it.
 *
 * The net is the amount that, with erp_apply_rate() on top, comes back to the
 * gross; where rounding leaves no such amount the nearest one is kept and the
 * tax is what is left, a kurus away from rate x net at most. Net and tax add
 * up to the gross exactly, always.
 *
 * @param int   $gross  Kurus, tax included
 * @param float $rate   Percentage
 * @return array ['net' => int, 'tax' => int]
 */
function erp_split_gross($gross, $rate)
{
    $gross = (int) $gross;
    $rate = (float) $rate;

    if (($rate <= 0) || ($gross === 0)) {
        return array('net' => $gross, 'tax' => 0);
    }

    $net = (int) round($gross * 100 / (100 + $rate));

    foreach (array($net, $net - 1, $net + 1) as $candidate) {
        if (($candidate + erp_apply_rate($candidate, $rate)) === $gross) {
            $net = $candidate;
            break;
        }
    }

    return array('net' => $net, 'tax' => $gross - $net);
}

/**
 * The amount before tax that comes to a total once the tax at the rate is
 * taken on the whole of it (erp_apply_rate()); null when no amount does.
 *
 * There is one at most: a kurus more on the amount puts one or two on the
 * total, so at 20% one total in six (3 kurus off a multiple of 6, such as
 * 57.93) is never reached, at 10% one in eleven. A document whose lines at
 * one rate come to such a total cannot have its tax taken on their sum, the
 * way an e-document provider takes it.
 *
 * @param int   $total  Kurus, tax included
 * @param float $rate   Percentage
 * @return int|null
 */
function erp_rate_amount($total, $rate)
{
    $total = (int) $total;
    $near = (int) round($total * 100 / (100 + (float) $rate));

    foreach (array($near, $near - 1, $near + 1) as $amount) {
        if (($amount >= 0) && (($amount + erp_apply_rate($amount, $rate)) === $total)) {
            return $amount;
        }
    }

    return null;
}

/**
 * Convert an amount into the base currency at a given exchange rate.
 *
 * The one place a document-currency figure becomes a base-currency one. The
 * ledger, the settlements and the invoice header all call this, so the same
 * amount at the same rate is the same number of kurus everywhere.
 *
 * @param int   $kurus          Amount in the document currency
 * @param float $exchange_rate  Base units per unit of the document currency
 * @return int  Kurus of the base currency
 */
function erp_to_base($kurus, $exchange_rate)
{
    return (int) round(((int) $kurus) * ((float) $exchange_rate));
}

/**
 * erp_to_base() into a currency counted in the step given: whole units where
 * it has no decimals. Rounded once, on the product, so 1512.4996 yen is 1512
 * and not 1512.50 first; the six places take a float's last digits off a half.
 *
 * @param int|float $kurus
 * @param float     $exchange_rate  units of the wanted currency per unit of the amount's
 * @param int       $step           pg_currency_minor_step() of the wanted currency
 * @return int  hundredths
 */
function erp_to_step($kurus, $exchange_rate, $step)
{
    if ((int) $step <= 1) {
        return erp_to_base($kurus, $exchange_rate);
    }

    return ((int) round(round(((float) $kurus) * ((float) $exchange_rate) / (int) $step, 6))) * (int) $step;
}

/**
 * An exchange rate as the text a rate column stores: ERP_RATE_DECIMALS
 * decimals and a dot, never the scientific form a float cast gives a small
 * rate (6.13E-5).
 *
 * @param float|string $exchange_rate  Base units per unit of the document currency
 * @return string
 */
function erp_rate_text($exchange_rate)
{
    return number_format((float) $exchange_rate, ERP_RATE_DECIMALS, '.', '');
}

/**
 * Whether two exchange rates are the same once stored: within half of the
 * last decimal a rate column keeps.
 *
 * @param float|string $a
 * @param float|string $b
 * @return bool
 */
function erp_rate_same($a, $b)
{
    return abs((float) $a - (float) $b) < (0.5 / pow(10, ERP_RATE_DECIMALS));
}

/**
 * Why an exchange rate typed on a document cannot be taken, or '' when it can:
 * one the rate columns cannot store, or not a number at all.
 *
 * @param float $exchange_rate  Base units per unit of the document currency
 * @return string  Translated reason, '' when the rate is fine
 */
function erp_exchange_rate_refusal($exchange_rate)
{
    $exchange_rate = (float) $exchange_rate;

    if (is_nan($exchange_rate) || ($exchange_rate < 0)) {
        return lang('Enter an exchange rate greater than zero.');
    }

    if ($exchange_rate > ERP_MAX_EXCHANGE_RATE) {
        return lang('The exchange rate is too large.');
    }

    return '';
}

/**
 * Whether an amount converted at a rate stays within ERP_MAX_BASE_AMOUNT, so
 * erp_to_base() returns a true integer; checked before a document is saved
 * or issued in a foreign currency.
 *
 * @param int|float $kurus          Amount in the document currency
 * @param float     $exchange_rate  Base units per unit of the document currency
 * @return bool
 */
function erp_base_amount_fits($kurus, $exchange_rate)
{
    return (abs((float) $kurus) * abs((float) $exchange_rate)) <= ERP_MAX_BASE_AMOUNT;
}

/**
 * Rows of money in whole units of a currency without decimals: the figures
 * named in $fields divided by its smallest unit, so that what is worked out
 * on them is whole (erp_money_from_units() takes it back). Null when a figure
 * is not whole: the document was written in hundredths and keeps them.
 *
 * @param array    $rows    key => row
 * @param string[] $fields  the money fields; one a row does not hold is passed over
 * @param int      $step    pg_currency_minor_step() of the rows' currency
 * @return array|null
 */
function erp_money_in_units($rows, $fields, $step)
{
    foreach ($rows as $key => $row) {
        foreach ($fields as $field) {
            if (!isset($row[$field])) {
                continue;
            }

            if (((int) $row[$field] % $step) !== 0) {
                return null;
            }

            $rows[$key][$field] = intdiv((int) $row[$field], $step);
        }
    }

    return $rows;
}

/**
 * Rows worked out in whole units back in hundredths (erp_money_in_units()).
 *
 * @param array    $rows
 * @param string[] $fields
 * @param int      $step
 * @return array
 */
function erp_money_from_units($rows, $fields, $step)
{
    foreach ($rows as $key => $row) {
        foreach ($fields as $field) {
            if (isset($row[$field])) {
                $rows[$key][$field] = (int) $row[$field] * $step;
            }
        }
    }

    return $rows;
}

/**
 * A line's amount from its unit price and quantity.
 *
 * Quantities are decimals (1.5 metres), so this is the module's one
 * multiplication of money by a quantity. The quantity is taken at the four
 * places it is stored with, and the result rounds half away from zero on the
 * exact product (erp_multiply_units()): 13.10 x 1.15 is 15.065, so 15.07.
 *
 * @param int   $unit_price  Kurus
 * @param float $quantity
 * @return int|float  Kurus; a float only on a 32-bit build, past PHP_INT_MAX
 */
function erp_line_total($unit_price, $quantity)
{
    return erp_multiply_units((int) $unit_price, erp_decimal_units($quantity, 4), 10000);
}

/**
 * Whether a line's quantity or price can be multiplied safely.
 *
 * The cap keeps every total within an integer: 200 lines at the cap, with
 * both taxes at 100%, stay far under PHP_INT_MAX. Past it the product wrapped
 * when cast and a draft saved with random totals.
 *
 * @param int|float $unit_price  Kurus
 * @param float     $quantity
 * @return bool
 */
function erp_line_amount_fits($unit_price, $quantity)
{
    $quantity = abs((float) $quantity);

    if ($quantity >= ERP_MAX_QUANTITY) {
        return false;
    }

    return (abs((float) $unit_price) * $quantity) <= ERP_MAX_LINE_AMOUNT;
}

/**
 * A decimal text as an exact price: no zeros in front or at the end, a point
 * for the mark, no "-0" ("0.0850" is "0.085", "1.00" is "1"). Pure.
 *
 * An exact price is a text because no number holds every one of them: a
 * price up to ERP_MAX_LINE_AMOUNT is past an integer in millionths, and a
 * float has no 0.085.
 *
 * @param string $text
 * @param int    $decimals  the most it can have
 * @return string|null  null for a text that is no decimal, or has more
 */
function erp_price_canonical($text, $decimals)
{
    if (preg_match('/^(-?)0*([0-9]+)(?:\.([0-9]*))?$/D', $text, $match) !== 1) {
        return null;
    }

    $fraction = rtrim($match[3] ?? '', '0');

    if (strlen($fraction) > $decimals) {
        return null;
    }

    $price = $match[2] . (($fraction !== '') ? ('.' . $fraction) : '');

    return (($match[1] === '-') && ($price !== '0')) ? ('-' . $price) : $price;
}

/**
 * A float with the fewest decimals that are this float again: 0.085, never
 * 0.08500000000000001 or 1.0E-5. Pure.
 *
 * @param float $value
 * @return string
 */
function erp_price_float_text($value)
{
    for ($places = 0; $places <= 10; $places++) {
        if ((float) sprintf('%.' . $places . 'F', $value) === $value) {
            return sprintf('%.' . $places . 'F', $value);
        }
    }

    return sprintf('%.17F', $value);
}

/**
 * A price with a point for its decimal mark and no grouping, as the API, a
 * file's own format or a line kept as JSON holds it, as an exact price. The
 * site's separators do not count here: "1.085" is a little over one
 * everywhere. A box is read with erp_price_typed(). Pure.
 *
 * @param mixed $value
 * @return string|null  null for no decimal, or more than ERP_PRICE_DECIMALS
 */
function erp_price_decimal($value)
{
    $value = is_float($value) ? erp_price_float_text($value) : $value;

    return (is_string($value) || is_int($value)) ? erp_price_canonical(trim((string) $value), ERP_PRICE_DECIMALS) : null;
}

/**
 * The figure of a price box with every decimal typed, read by
 * pg_amount_typed_figure(): the site's decimal mark settles "1.085". A minus
 * counts wherever it stands, as erp_kurus() takes it ("€-5").
 *
 * @param mixed $typed
 * @return string  '' without a digit
 */
function erp_price_typed_figure($typed)
{
    if (is_float($typed)) {
        return erp_price_float_text($typed);
    }

    $typed = is_scalar($typed) ? (string) $typed : '';
    $figure = pg_amount_typed_figure(preg_replace('/[^0-9.,]/', '', $typed));

    return (($figure !== '') && (strpos($typed, '-') !== false)) ? ('-' . $figure) : $figure;
}

/**
 * A typed unit price as an exact price; '0' for an empty box. Never rounded:
 * a figure with more than ERP_PRICE_DECIMALS decimals is null, and
 * erp_price_decimals_refusal() with that limit says why. The twin is
 * pgPriceBox.read() in assets/js/pg_price_box.js.
 *
 * @param mixed $typed  the text of the box; a number is taken as it is
 * @return string|null  null too for what is no figure (erp_typed_price_ok())
 */
function erp_price_typed($typed)
{
    if (is_int($typed) || is_float($typed)) {
        return erp_price_decimal($typed);
    }

    if (!erp_typed_price_ok($typed)) {
        return null;
    }

    $figure = erp_price_typed_figure($typed);

    return ($figure === '') ? '0' : erp_price_canonical($figure, ERP_PRICE_DECIMALS);
}

/**
 * The parts of an exact price, null for a text that is none. Six decimals at
 * most: what the *_fine columns count. Pure.
 *
 * @param mixed $price
 * @return array|null  sign ('' or '-'), whole, fraction (digits, no zeros at
 *                     the end)
 */
function erp_price_parts($price)
{
    $price = is_scalar($price) ? erp_price_canonical((string) $price, 6) : null;

    if ($price === null) {
        return null;
    }

    $parts = explode('.', ltrim($price, '-'));

    return array('sign' => ($price[0] === '-') ? '-' : '', 'whole' => $parts[0], 'fraction' => $parts[1] ?? '');
}

/**
 * An exact price as the two columns that keep it: the price in hundredths,
 * rounded half away from zero, and the whole price in millionths where it is
 * finer than a hundredth, else 0. Hundredths of the main unit in every
 * currency, as every ERP amount is stored: 1.255 dinars are finer, 0.50 yen
 * are not. Ask erp_price_fits() first. Pure.
 *
 * @param string $price
 * @return array  price, fine: integers, or their digits where the PHP build's
 *                integer is too small; both 0 for a text that is no price
 */
function erp_price_pair($price)
{
    $parts = erp_price_parts($price);

    if ($parts === null) {
        return array('price' => 0, 'fine' => 0);
    }

    $number = function ($digits, $more) use ($parts) {
        $digits = ltrim($digits, '0');
        $digits = ($digits === '') ? '0' : $digits;
        $value = $digits + $more;

        if (is_int($value)) {
            return ($parts['sign'] === '-') ? -$value : $value;
        }

        return $parts['sign'] . (($more === 0) ? $digits : sprintf('%.0F', $value));
    };

    $fraction = $parts['fraction'];

    return array(
        'price' => $number($parts['whole'] . substr(str_pad($fraction, 2, '0'), 0, 2), ((int) substr($fraction, 2, 1) >= 5) ? 1 : 0),
        'fine' => (strlen($fraction) > 2) ? $number($parts['whole'] . str_pad($fraction, 6, '0'), 0) : 0,
    );
}

/**
 * A stored whole number of hundredths (2) or millionths (6) as an exact
 * price. Pure.
 *
 * @param int|float|string|null $units
 * @param int                   $places
 * @return string
 */
function erp_price_from_units($units, $places)
{
    $units = is_float($units) ? sprintf('%.0F', $units) : trim((string) $units);

    if (preg_match('/^(-?)([0-9]+)$/D', $units, $match) !== 1) {
        return '0';
    }

    $digits = str_pad($match[2], $places + 1, '0', STR_PAD_LEFT);

    return erp_price_canonical($match[1] . substr($digits, 0, -$places) . '.' . substr($digits, -$places), $places);
}

/**
 * An exact price as a whole number of millionths, to add up and divide costs
 * with; erp_price_from_units($number, 6) is the way back. Pure.
 *
 * @param string $price
 * @return int|float  A float where the PHP build's integer is too small
 */
function erp_price_millionths($price)
{
    $parts = erp_price_parts($price);

    return ($parts === null) ? 0 : ($parts['sign'] . $parts['whole'] . str_pad($parts['fraction'], 6, '0')) + 0;
}

/**
 * The exact price of a row, from its two columns: the one reader of the pair.
 *
 * The fine column counts only while it rounds to the other one. Every writer
 * fills the old column, and one that does not know the fine column changes
 * it alone, so where they disagree the fine price is out of date. A row read
 * before the site's update added the fine column has no such key and is its
 * old column. Pure.
 *
 * @param array  $row
 * @param string $column  unit_price, price, avg_cost, last_cost or unit_cost;
 *                        the fine column is the same name with _fine
 * @return string
 */
function erp_price_exact($row, $column)
{
    $price = erp_price_from_units($row[$column] ?? 0, 2);
    $fine = erp_price_from_units($row[$column . '_fine'] ?? 0, 6);

    if (($fine === '0') || ((string) erp_price_pair($fine)['price'] !== (string) erp_price_pair($price)['price'])) {
        return $price;
    }

    return $fine;
}

/**
 * The fine column of a row for a copy of it, beside the old column: the pair
 * is read together, so a fine price out of date is not carried on. Nothing
 * for a price of whole hundredths, so a line kept as JSON stays as it was
 * written before the column existed (a quote's signature is over it). Pure.
 *
 * @param array  $row
 * @param string $column  as for erp_price_exact()
 * @return array  the fine column => millionths, or empty
 */
function erp_price_fine_of($row, $column)
{
    $fine = erp_price_pair(erp_price_exact($row, $column))['fine'];

    return ((string) $fine === '0') ? array() : array($column . '_fine' => $fine);
}

/**
 * Whether an exact price is finer than a hundredth (0.085), so that one
 * column of whole hundredths does not hold it. Pure.
 *
 * @param string $price
 * @return bool
 */
function erp_price_is_fine($price)
{
    $parts = erp_price_parts($price);

    return ($parts !== null) && (strlen($parts['fraction']) > 2);
}

/**
 * Whether an account's terms hold an own price for the product: 0.004 is one,
 * though its hundredths are 0. Pure.
 *
 * @param array $terms  price and, where the site has it, price_fine
 * @return bool
 */
function erp_account_terms_own_price($terms)
{
    return (float) erp_price_exact($terms, 'price') > 0;
}

/**
 * A line's amount from its exact price and quantity: erp_line_total() for a
 * price finer than a hundredth, and the same figure for any other. Rounded
 * once, half away from zero, on the exact product: 0.085 x 8,430 is 716.55.
 * The caller takes it to the currency's step (pg_round_to_step()), as there,
 * or passes the step to have the amount counted in it, still rounded once.
 * The twin is priceLineTotal() in assets/js/erp_invoice_editor.js. Pure.
 *
 * On a 32-bit build the steps run on floats and are exact for a price of up
 * to five decimals; six with a quantity of four may pass 2^53.
 *
 * @param string $price
 * @param float  $quantity
 * @param int    $step  what the amount is counted in: 1 for hundredths, 100
 *                      for whole units
 * @return int|float  Hundredths; a float only on a 32-bit build, past PHP_INT_MAX
 */
function erp_price_line_total($price, $quantity, $step = 1)
{
    $parts = erp_price_parts($price);

    if ($parts === null) {
        return 0;
    }

    $fraction = str_pad($parts['fraction'], 2, '0');
    $units = ($parts['whole'] . $fraction) + 0;

    return erp_multiply_units(($parts['sign'] === '-') ? -$units : $units, erp_decimal_units($quantity, 4), 10000 * (int) pow(10, strlen($fraction) - 2) * max(1, (int) $step));
}

/**
 * Whether an exact price can be stored and multiplied by the quantity:
 * erp_line_amount_fits(), the hold a typed price has at ten times the line
 * cap, and the reach of a *_fine column. False for a text that is no price.
 * Pure.
 *
 * @param string|null $price
 * @param float       $quantity
 * @return bool
 */
function erp_price_fits($price, $quantity)
{
    $parts = erp_price_parts($price);

    if ($parts === null) {
        return false;
    }

    // Bounds alone, far above what a float rounds: no amount comes from it.
    $size = (float) ($parts['whole'] . '.' . $parts['fraction']);

    if ((($size * 100) > (10 * ERP_MAX_LINE_AMOUNT)) || ((strlen($parts['fraction']) > 2) && ((float) $parts['whole'] >= ERP_MAX_FINE_PRICE))) {
        return false;
    }

    return erp_line_amount_fits($size * 100, $quantity);
}

/**
 * How many decimals an exact price is written with at least: those of its
 * currency (0.50, 1.250 in dinars), none for a whole price in a currency
 * without decimals. Pure.
 *
 * @param string $price
 * @param string $currency  '' for two
 * @return int
 */
function erp_price_least_decimals($price, $currency)
{
    return max((strpos((string) $price, '.') === false) ? 0 : 2, pg_currency_written_decimals($currency));
}

/**
 * An exact price's figure as the ERP writes it: the currency's decimals, and
 * more only where the price has them (0.085, not 0.0850; 1.10, not 1.1).
 * The twin is priceText() in assets/js/erp_invoice_editor.js.
 *
 * @param string $price
 * @param string $currency
 * @return string  Plain text
 */
function erp_price_text($price, $currency)
{
    return erp_decimal_text($price, null, erp_price_least_decimals($price, $currency));
}

/**
 * An exact price with its currency's sign, placed as erp_money_out_currency()
 * places it; the same text for a price of whole hundredths.
 *
 * @param string $price
 * @param string $currency
 * @return string  Plain text, for callers to put through h()
 */
function erp_price_out($price, $currency)
{
    $marks = erp_currency_marks($currency);
    $figure = erp_price_text($price, $currency);

    return pg_money_placed(ltrim($figure, '-'), $marks['symbol'], $marks['suffix'], ($figure[0] === '-') ? '-' : '');
}

/**
 * An exact price as a box is filled with it: the site's decimal mark and no
 * grouping, so erp_price_typed() reads the same price back. The exact price
 * itself would not do: "1.085" is 1085 where a comma is written. A box that
 * assets/js/pg_price_box.js writes out is filled with erp_price_box_text().
 *
 * @param string $price
 * @param string $currency
 * @return string
 */
function erp_price_input($price, $currency)
{
    return erp_decimal_text($price, array('decimal' => erp_number_separators()['decimal'], 'thousands' => ''), erp_price_least_decimals($price, $currency));
}

/**
 * Split an amount across lines in proportion to their weights.
 *
 * Used wherever a figure held once on a document has to be shown per line - an
 * order discount, say, which sits on the order header but has to appear against
 * the lines on the invoice.
 *
 * The parts always add up to the total. Each line gets its floor share, and the
 * kurus left over go to the lines with the largest remainders, biggest first
 * and equal ones in the lines' own order; rounding each line on its own would
 * leave the document a kurus or two short of itself. The checkout splits an
 * order's tax with the same rule (pg_tax_spread()).
 *
 * @param int   $total    Kurus to distribute
 * @param array $weights  key => weight (line totals, usually)
 * @return array  key => kurus, summing exactly to $total
 */
function erp_allocate($total, $weights)
{
    $total = (int) $total;
    $shares = array();

    $sum = 0;
    foreach ($weights as $key => $weight) {
        $weight = (int) $weight;
        $shares[$key] = 0;
        $sum += $weight;
    }

    if (($sum <= 0) || empty($weights)) {
        // Nothing to go on. The whole amount lands on the first line rather
        // than disappearing, because a document that does not add up is worse
        // than one with an odd-looking line.
        $keys = array_keys($weights);
        if (!empty($keys)) {
            $shares[$keys[0]] = $total;
        }
        return $shares;
    }

    $remainders = array();
    $position = array();
    $allocated = 0;

    foreach ($weights as $key => $weight) {
        $exact = ($total * (int) $weight) / $sum;
        $floor = (int) floor($exact);
        $shares[$key] = $floor;
        $remainders[$key] = $exact - $floor;
        $position[$key] = count($position);
        $allocated += $floor;
    }

    $left = $total - $allocated;

    if ($left !== 0) {
        $step = ($left > 0) ? 1 : -1;
        // Equal remainders are ordered by position, not left to arsort():
        // sorting is stable only from PHP 8.0, and before it the equal
        // remainders of more than 16 lines came out in another order, so the
        // kurus went to other lines on PHP 7 than on PHP 8.
        $order = array_keys($remainders);
        usort($order, function ($a, $b) use ($remainders, $position) {
            if ($remainders[$a] == $remainders[$b]) {
                return $position[$a] - $position[$b];
            }
            return ($remainders[$a] < $remainders[$b]) ? 1 : -1;
        });
        if ($left < 0) {
            $order = array_reverse($order);
        }
        $index = 0;
        $count = count($order);
        while (($left !== 0) && ($count > 0)) {
            $shares[$order[$index % $count]] += $step;
            $left -= $step;
            $index++;
        }
    }

    return $shares;
}

/**
 * Whole-percent shares of a set of amounts, adding up to exactly 100.
 *
 * Rounding each share on its own makes three equal parts read 33% each, 99%
 * in all, and leaves a stacked bar short of its track; the shares are split
 * by largest remainder instead (erp_allocate()). A non-zero amount below half
 * a percent can come out as 0, so a caller that prints the share checks the
 * amount too.
 *
 * @param array $amounts  key => amount (kurus), none below 0
 * @return array  key => whole percent; all 0 when the amounts sum to 0
 */
function erp_percent_shares($amounts)
{
    $sum = 0;
    foreach ($amounts as $amount) {
        $sum += (int) $amount;
    }

    if ($sum <= 0) {
        return array_fill_keys(array_keys($amounts), 0);
    }

    return erp_allocate(100, $amounts);
}

/**
 * A document's taxes, each taken once on the sum of the lines at its rate.
 *
 * Lines with the same VAT rate and the same withholding rate form a group. The
 * group's VAT is erp_apply_rate() on the sum of its lines' net amounts and is
 * spread back over those lines by largest remainder (erp_allocate()), so the
 * lines add up to their group and each stays within a kurus of the VAT it
 * would carry on its own. A withheld line and a plain one at the same rate are
 * two groups.
 *
 * The withholding is every group's VAT times its withholding rate, summed over
 * the document and rounded once - the one rounding here that is not
 * erp_apply_rate(), because a rounding per group would round the document's
 * withholding several times. It is spread over the withheld lines in
 * proportion to what each of them withholds. The second tax is taken per its
 * own rate on the sum of the same net amounts and is never withheld.
 *
 * Taking a tax on the sum instead of line by line is also how an e-document
 * provider that works the taxes out from the rates reaches its figures, so a
 * document built here has the same totals there, to the kurus.
 *
 * @param array $lines  key => [
 *                          'net'              => int, kurus after discount, zero or more
 *                          'tax_rate'         => float, VAT percentage
 *                          'withholding_rate' => float, percentage of the VAT withheld
 *                          'tax2_rate'        => float, second tax percentage
 *                      ]; a missing rate is zero
 * @param int   $step   pg_currency_minor_step() of the document's currency: each tax and each
 *                      line's share in whole units of a currency without decimals, unless a net
 *                      is not whole (erp_money_in_units())
 * @return array [
 *     'lines'       => key => ['vat' => int, 'tax2' => int, 'withholding' => int],
 *     'groups'      => list of ['tax_rate', 'withholding_rate', 'net', 'vat'],
 *                      in the order the groups first appear,
 *     'vat'         => int,
 *     'tax2'        => int,
 *     'withholding' => int,
 * ]
 */
function erp_rate_vat($lines, $step = 1)
{
    $step = (int) $step;

    if (($step > 1) && (($units = erp_money_in_units((array) $lines, array('net'), $step)) !== null)) {
        $taxes = erp_rate_vat($units);
        $taxes['lines'] = erp_money_from_units($taxes['lines'], array('vat', 'tax2', 'withholding'), $step);
        $taxes['groups'] = erp_money_from_units($taxes['groups'], array('net', 'vat'), $step);

        foreach (array('vat', 'tax2', 'withholding') as $total) {
            $taxes[$total] *= $step;
        }

        return $taxes;
    }

    $out = array();
    $groups = array();
    $members = array();
    $tax2_groups = array();
    $tax2_members = array();

    foreach ((array) $lines as $key => $line) {
        $net = (int) ($line['net'] ?? 0);
        $tax_rate = (float) ($line['tax_rate'] ?? 0);
        // Nothing is withheld from a line that carries no VAT.
        $withholding_rate = ($tax_rate > 0) ? (float) ($line['withholding_rate'] ?? 0) : 0.0;
        $tax2_rate = (float) ($line['tax2_rate'] ?? 0);

        $out[$key] = array('vat' => 0, 'tax2' => 0, 'withholding' => 0);

        // A rate comes as a float from a form and as a DECIMAL string from the
        // database; three places is the rate columns' own scale.
        $group = sprintf('%.3F|%.3F', $tax_rate, $withholding_rate);
        if (!isset($groups[$group])) {
            $groups[$group] = array(
                'tax_rate' => $tax_rate,
                'withholding_rate' => $withholding_rate,
                'net' => 0,
                'vat' => 0,
            );
            $members[$group] = array();
        }
        $groups[$group]['net'] += $net;
        $members[$group][$key] = $net;

        if ($tax2_rate > 0) {
            $tax2_group = sprintf('%.3F', $tax2_rate);
            if (!isset($tax2_groups[$tax2_group])) {
                $tax2_groups[$tax2_group] = array('rate' => $tax2_rate, 'net' => 0);
                $tax2_members[$tax2_group] = array();
            }
            $tax2_groups[$tax2_group]['net'] += $net;
            $tax2_members[$tax2_group][$key] = $net;
        }
    }

    $vat_total = 0;
    $withheld = 0.0;
    $withholding_weights = array();

    foreach ($groups as $group => $data) {
        $vat = erp_apply_rate($data['net'], $data['tax_rate']);
        $groups[$group]['vat'] = $vat;
        $vat_total += $vat;

        foreach (erp_allocate($vat, $members[$group]) as $key => $share) {
            $out[$key]['vat'] = $share;
        }

        if ($data['withholding_rate'] > 0) {
            $withheld += $vat * $data['withholding_rate'];
            // erp_allocate() takes whole weights: thousandths of a kurus keep
            // a rate's three places.
            foreach (array_keys($members[$group]) as $key) {
                $withholding_weights[$key] = (int) round($out[$key]['vat'] * $data['withholding_rate'] * 1000);
            }
        }
    }

    $withholding_total = (int) round($withheld / 100);

    if ($withholding_total !== 0) {
        foreach (erp_allocate($withholding_total, $withholding_weights) as $key => $share) {
            $out[$key]['withholding'] = $share;
        }
    }

    $tax2_total = 0;

    foreach ($tax2_groups as $group => $data) {
        $tax2 = erp_apply_rate($data['net'], $data['rate']);
        $tax2_total += $tax2;

        foreach (erp_allocate($tax2, $tax2_members[$group]) as $key => $share) {
            $out[$key]['tax2'] = $share;
        }
    }

    return array(
        'lines' => $out,
        'groups' => array_values($groups),
        'vat' => $vat_total,
        'tax2' => $tax2_total,
        'withholding' => $withholding_total,
    );
}

/**
 * An amount as an input box is filled with: the store's separators and no
 * currency symbol or minus (5.536,40), since the box's adornment names the
 * currency and erp_kurus() reads the figure back. A whole amount of a
 * currency without decimals has none (pg_money_decimals()).
 *
 * @param int    $kurus
 * @param string $currency  the box's currency; '' keeps two decimals
 * @return string
 */
function erp_money_input($kurus, $currency = '')
{
    $separators = erp_number_separators();
    $amount = abs((int) $kurus) / 100;

    return number_format($amount, pg_money_decimals($amount, $currency), $separators['decimal'], $separators['thousands']);
}

/**
 * Format kurus for the screen, in the base currency.
 *
 * @param int  $kurus
 * @param bool $show_sign  true keeps a leading minus on negative amounts
 * @return string
 */
function erp_money_out($kurus, $show_sign = true)
{
    return erp_money_out_currency($kurus, defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '', $show_sign);
}

/**
 * What a figure in a currency is written with: the base symbol for the base
 * currency, the symbol the currencies table lists for another, else its ISO
 * code after the figure. A symbol stored as an entity (&euro;) comes back as
 * the character it stands for; plain text, for callers to escape.
 *
 * @param string $currency_code
 * @return array  array('symbol' => string, 'suffix' => string,
 *                'decimals' => int), decimals as it is written with
 *                (pg_currency_written_decimals())
 */
function erp_currency_marks($currency_code)
{
    static $symbols = null;

    $currency_code = strtoupper(trim((string) $currency_code));

    $symbol = '';
    $suffix = '';

    if (defined('BASE_CURRENCY_CODE') && ($currency_code === strtoupper((string) BASE_CURRENCY_CODE))) {
        $symbol = (string) BASE_CURRENCY_SYMBOL;
    } elseif ($currency_code !== '') {
        // Read only for another currency: a screen of home-currency figures
        // needs no table read.
        if ($symbols === null) {
            $symbols = array();
            foreach ((array) db_items("SELECT code, symbol FROM currencies") as $row) {
                $symbols[strtoupper(trim((string) $row['code']))] = (string) $row['symbol'];
            }
        }

        if (isset($symbols[$currency_code]) && (trim($symbols[$currency_code]) !== '')) {
            $symbol = $symbols[$currency_code];
        } else {
            $suffix = ' ' . $currency_code;
        }
    }

    if (($symbol !== '') && (mb_substr($symbol, 0, 1) === '&')) {
        $symbol = html_entity_decode($symbol, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    return array('symbol' => $symbol, 'suffix' => $suffix, 'decimals' => pg_currency_written_decimals($currency_code));
}

/**
 * Format kurus for the screen, in a named currency.
 *
 * The symbol comes from the currencies table (the base symbol for the base
 * currency; the ISO code when the store does not list the currency). No
 * conversion happens here: the amount is already in that currency. The
 * store-side price helpers multiply by the visitor's exchange rate, which is
 * right for a shop window and wrong for a ledger - an operator whose browser
 * had picked another currency for the shop would otherwise read every ERP
 * figure converted, under the wrong symbol.
 *
 * @param int    $kurus
 * @param string $currency_code
 * @param bool   $show_sign  true keeps a leading minus on negative amounts
 * @return string  Plain text, for callers to put through h()
 */
function erp_money_out_currency($kurus, $currency_code, $show_sign = true)
{
    $kurus = (int) $kurus;
    $marks = erp_currency_marks($currency_code);
    $symbol = $marks['symbol'];
    $suffix = $marks['suffix'];

    $separators = erp_number_separators();
    $figure = number_format(abs($kurus) / 100, pg_money_decimals($kurus / 100, $currency_code), $separators['decimal'], $separators['thousands']);

    return pg_money_placed($figure, $symbol, $suffix, (($kurus < 0) && $show_sign) ? '-' : '');
}

/**
 * The position of an account kept in another currency, written beside its
 * base-currency balance. The figure is unsigned, as the base one is, and the
 * side the screen writes beside the base balance covers both; when the two
 * run opposite ways (a base-currency payment on a foreign-currency account,
 * or an exchange difference) or the base balance is zero, the figure names
 * its own side, so it never reads as running the base balance's way.
 * Plain text, for callers to escape.
 *
 * @param int    $balance_fc    Signed, in the account's currency; positive is owed to the shop
 * @param int    $balance_base  Signed, in the base currency
 * @param string $currency_code The account's currency
 * @return string
 */
function erp_balance_fc_text($balance_fc, $balance_base, $currency_code)
{
    $balance_fc = (int) $balance_fc;
    $text = erp_money_out_currency(abs($balance_fc), $currency_code);

    if (!erp_balance_fc_names_side($balance_fc, $balance_base)) {
        return $text;
    }

    return $text . ' ' . (($balance_fc > 0) ? lang('owes you') : lang('you owe'));
}

/**
 * Whether an own-currency position must say its own side beside the base
 * balance: it is not zero, and the base balance is zero or runs the other way.
 * Shared by the panel figure (erp_balance_fc_text()) and the reconciliation
 * letter, which words the side from the account's point of view.
 *
 * @param int $balance_fc    Signed, in the account's currency
 * @param int $balance_base  Signed, in the base currency
 * @return bool
 */
function erp_balance_fc_names_side($balance_fc, $balance_base)
{
    $balance_fc = (int) $balance_fc;
    $balance_base = (int) $balance_base;

    return ($balance_fc !== 0) && (($balance_base === 0) || (($balance_fc > 0) !== ($balance_base > 0)));
}
