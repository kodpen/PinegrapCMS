<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The currency an order is charged in, and its rate.
 *
 * An order keeps its amounts in the currency it was charged in: every stored
 * total stays as it was charged, and no second total in the base currency is
 * stored. orders.charged_currency names that currency ('' for the base one)
 * and orders.charged_rate is how many base units one charged unit was worth
 * on the order's day. An order without a charged currency is in the base
 * currency, as every web order has been so far; a marketplace order may be
 * in the marketplace's currency.
 *
 * A sum over orders reads base units through pg_order_base_sql(); one order's
 * amount turns into base units with pg_order_base_amount(); a screen prints
 * an order's amount in its own currency with pg_order_money(). An order whose
 * rate is not known counts 0 in a base sum rather than its foreign figure as
 * if it were base.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The move to another base currency (its orders' part loads on demand).
require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move.php');

// What a new sale does while the shop moves.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_sale.php');

// The mail that names a recorded payment in its order's currency.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_paid_mail.php');

// Seconds of a general job tick the fill of the older marketplace orders may
// use.
define('PG_ORDER_CURRENCY_FILL_SECONDS', 5);

// Orders read per query by the fill.
define('PG_ORDER_CURRENCY_FILL_BATCH', 1000);

/**
 * A currency code as the order columns hold it: three letters in upper case,
 * '' for anything else. Pure.
 *
 * @param mixed $code
 * @return string
 */
function pg_order_currency_code($code)
{
    $code = strtoupper(trim((string) $code));

    return (preg_match('/^[A-Z]{3}$/', $code) === 1) ? $code : '';
}

/**
 * How many decimals an amount of a currency is kept to: none for the
 * currencies without a minor unit, two for every other code, those counted
 * in thousandths included (pg_currency_thousandths()). How many it prints
 * with is pg_money_decimals(). The payment drivers keep their own lists for
 * how they write an amount to their API. Pure.
 *
 * @param string $code
 * @return int  0 or 2
 */
function pg_currency_decimals($code)
{
    return in_array(pg_order_currency_code($code), pg_currency_whole_codes(), true) ? 0 : 2;
}

/**
 * The currencies without a minor unit. The only list of them. Pure.
 *
 * @return array  codes
 */
function pg_currency_whole_codes()
{
    return array('BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'JPY', 'KMF', 'KRW', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF');
}

/**
 * The currencies counted in thousandths (ISO 4217): the dinars and the Omani
 * rial. Their amounts are kept in hundredths like all others, print with a
 * third decimal that is always 0 and take no other one typed
 * (pg_money_fraction_refusal()). The only list of them. Pure.
 *
 * @return array  codes
 */
function pg_currency_thousandths_codes()
{
    return array('BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND');
}

/**
 * Whether a currency is one of pg_currency_thousandths_codes(). Pure.
 *
 * @param string $code
 * @return bool
 */
function pg_currency_thousandths($code)
{
    return in_array(pg_order_currency_code($code), pg_currency_thousandths_codes(), true);
}

/**
 * How many decimals a currency is written with (ISO 4217). Pure.
 *
 * @param string $code
 * @return int  0, 2 or 3
 */
function pg_currency_written_decimals($code)
{
    return pg_currency_thousandths($code) ? 3 : pg_currency_decimals($code);
}

/**
 * The smallest unit of a currency in the hundredths every amount is stored
 * in: 100 for a currency without decimals, 1 for any other. Pure.
 *
 * @param string $code
 * @return int
 */
function pg_currency_minor_step($code)
{
    return (pg_currency_decimals($code) === 0) ? 100 : 1;
}

/**
 * How many decimals an amount prints with in a currency: none for a whole
 * amount in a currency without decimals, three in one counted in
 * thousandths, two for anything else. A fraction a currency without
 * decimals should not have (an older order, a price typed as 19.99) is
 * printed, never hidden behind a rounded figure. Pure.
 *
 * @param float|int|string $amount  major units
 * @param string           $code
 * @return int  0, 2 or 3
 */
function pg_money_decimals($amount, $code)
{
    if (pg_currency_thousandths($code)) {
        return 3;
    }

    if (pg_currency_decimals($code) !== 0) {
        return 2;
    }

    $minor = round((is_numeric($amount) ? (float) $amount : 0.0) * 100);

    return (fmod($minor, 100) == 0) ? 0 : 2;
}

/**
 * An amount's figure alone, with the site's separators and the decimals it
 * prints with in its currency (pg_money_decimals()). A third decimal is
 * always 0: a converted amount is rounded to the hundredths it is kept in.
 *
 * @param float|int|string $amount  major units
 * @param string           $code
 * @return string
 */
function pg_money_figure($amount, $code)
{
    if (pg_currency_thousandths($code)) {
        $amount = round(is_numeric($amount) ? (float) $amount : 0.0, 2);
    }

    // Before PHP 8.0 number_format() writes -0.004 as "-0.00".
    if (is_numeric($amount) && (round((float) $amount, 2) == 0)) {
        $amount = 0.0;
    }

    return pg_format_number($amount, pg_money_decimals($amount, $code));
}

/**
 * The site's choice of Settings > Languages > "Currency sign": '' for the
 * place the language writes it in, 'before' or 'after' for one place in
 * every language.
 *
 * @return string '' | 'before' | 'after'
 */
function pg_money_sign_choice()
{
    // Every page and mail with a price asks this first; the switch of the
    // online withdrawal, asked beside prices, comes in the same read.
    if (function_exists('pg_config_text_ahead') && !array_key_exists('currency_sign', pg_config_texts_kept())) {
        pg_config_text_ahead(array('currency_sign', 'withdrawal_online'));
    }

    $choice = function_exists('pg_config_text') ? pg_config_text('currency_sign') : '';

    return in_array($choice, array('before', 'after'), true) ? $choice : '';
}

/**
 * A language's pattern under the site's choice. A language that writes the
 * sign on the chosen side already keeps its own way (its space); another one
 * gets the plain form of that side. A space never wraps. Pure.
 *
 * @param string $pattern pg_tr_known_languages()'s last column
 * @param string $choice  pg_money_sign_choice()
 * @return string "-¤1", "-1 ¤", "¤ -1" ...
 */
function pg_money_sign_pattern_of($pattern, $choice)
{
    $after = (strpos($pattern, '¤') > strpos($pattern, '1'));

    if (($choice === 'before') && $after) {
        $pattern = '-¤1';
    } elseif (($choice === 'after') && !$after) {
        $pattern = '-1 ¤';
    }

    return str_replace(' ', "\u{00A0}", $pattern);
}

/**
 * A language's pattern in a store's country. Spanish is one language with two
 * ways: "129,00 €" in Spain, "$129.00" from Mexico to Chile, and with a space
 * after the sign in Peru, Argentina, Colombia, Uruguay and Paraguay (Unicode
 * CLDR 49.1, es-419 and the countries' own). Every other language keeps its
 * pattern. Pure.
 *
 * @param string $language
 * @param string $pattern pg_tr_known_languages()'s last column
 * @param string $country two letters, '' when the store names none
 * @return string
 */
function pg_money_sign_for_country($language, $pattern, $country)
{
    if ($language !== 'es') {
        return $pattern;
    }

    $country = strtoupper((string) $country);

    if (in_array($country, array('PE', 'AR', 'CO', 'UY', 'PY'), true)) {
        return '-¤ 1';
    }

    $close = array('MX', 'GT', 'HN', 'SV', 'NI', 'CR', 'PA', 'CU', 'DO', 'PR', 'US', 'VE', 'EC', 'BO', 'CL');

    return in_array($country, $close, true) ? '-¤1' : $pattern;
}

/**
 * Where the minus, the currency sign (¤) and the figure (1) stand in the
 * language being written (pg_page_language()): the page's, the e-mail's, else
 * the panel's. A language not on the list has the sign in front. The panel's
 * own Spanish asks the store's country too, as its separators do
 * (pg_number_separators()).
 *
 * @return string
 */
function pg_money_sign_pattern()
{
    static $kept = array();

    $language = function_exists('pg_page_language') ? pg_page_language() : 'en';
    $own = ($language === 'es') && function_exists('pg_number_store_country')
        && !(function_exists('pg_tr_active') && pg_tr_active()) && ($language === pg_software_language_spoken());
    $key = $language . ($own ? '|own' : '');

    if (!isset($kept[$key])) {
        if (!function_exists('pg_tr_known_languages')) {
            require_once(dirname(__DIR__) . '/translate/store.php');
        }

        $known = pg_tr_known_languages();
        $pattern = $known[$language][6] ?? '-¤1';

        if ($own) {
            $pattern = pg_money_sign_for_country($language, $pattern, pg_number_store_country());
        }

        $kept[$key] = pg_money_sign_pattern_of($pattern, pg_money_sign_choice());
    }

    return $kept[$key];
}

/**
 * A currency symbol without the blank it is stored with: the installer keeps
 * "AED" with a no-break space after it, which trim() leaves on. The blank may
 * be an entity. Pure.
 *
 * @param string|null $symbol  as stored or decoded
 * @return string
 */
function pg_money_symbol_bare($symbol)
{
    $blank = '(?:[\s\x{00A0}\x{202F}]|&nbsp;|&#160;|&#x0*a0;)+';
    $bare = preg_replace('/^' . $blank . '|' . $blank . '$/iu', '', (string) $symbol);

    return ($bare === null) ? trim((string) $symbol) : $bare;
}

/**
 * A figure with its currency sign where the language writes it: the one place
 * that puts the two together (software_place_money() and pgMoneyPlaced() are
 * its twins in the scripts). A currency code stays after the figure in every
 * language.
 *
 * @param string $figure  without its minus (pg_money_figure())
 * @param string $symbol  as stored or decoded, as the caller needs it; '' for
 *                        an amount named by its code alone
 * @param string $suffix  written after both, " USD"
 * @param string $sign    '' | '-' | '+'
 * @param string|null $pattern null = pg_money_sign_pattern()
 * @return string
 */
function pg_money_placed($figure, $symbol, $suffix = '', $sign = '', $pattern = null)
{
    if ((string) $symbol === '') {
        return $sign . $figure . $suffix;
    }

    $pattern = ($pattern === null) ? pg_money_sign_pattern() : $pattern;

    // A symbol stored with a blank of its own ("CHF ") brings it only where
    // the language writes the sign right before the figure.
    if ($pattern !== '-¤1') {
        $symbol = pg_money_symbol_bare($symbol);
    }

    return strtr($pattern, array('-' => $sign, '¤' => (string) $symbol, '1' => (string) $figure)) . $suffix;
}

/**
 * The currency an amount is in, as told by what is written around it: the
 * code after the figure, else the base currency for its symbol, else the
 * visitor's for theirs. '' when neither says it: two currencies can share a
 * symbol (JPY and CNY), so a caller that knows the code passes it.
 *
 * @param string|null $symbol  as stored, maybe an entity; null = the visitor's
 * @param string      $suffix  " USD"
 * @return string
 */
function pg_money_code_of($symbol, $suffix = '')
{
    $code = pg_order_currency_code(html_entity_decode((string) $suffix, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

    if ($code !== '') {
        return $code;
    }

    $visitor = defined('VISITOR_CURRENCY_CODE') ? (string) VISITOR_CURRENCY_CODE : '';

    if ($symbol === null) {
        return $visitor;
    }

    $plain = function ($value) {
        return pg_money_symbol_bare(html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    };
    $symbol = $plain($symbol);

    if ($symbol === '') {
        return '';
    }

    if (defined('BASE_CURRENCY_SYMBOL') && ($symbol === $plain(BASE_CURRENCY_SYMBOL))) {
        return defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : '';
    }

    return (defined('VISITOR_CURRENCY_SYMBOL') && ($symbol === $plain(VISITOR_CURRENCY_SYMBOL))) ? $visitor : '';
}

/**
 * Whether the site turns a base amount into another currency only to show it:
 * the visitor picked one, no market prices the page and no order kept in its
 * own currency is drawn.
 *
 * @return bool
 */
function pg_money_converts()
{
    return pg_order_display_converts() && !(function_exists('pg_market_pricing') && pg_market_pricing());
}

/**
 * A converted amount as it is shown: whole in a currency without decimals,
 * where the rate's fraction is nothing anybody stored or pays.
 *
 * @param float $amount  major units of the visitor's currency
 * @return float
 */
function pg_money_converted($amount)
{
    return (pg_money_converts() && (pg_currency_decimals(VISITOR_CURRENCY_CODE) === 0)) ? round($amount) : $amount;
}

/**
 * Stored hundredths rounded half away from zero to a currency's smallest
 * unit (pg_currency_minor_step()). As it is for a step of 1. Pure.
 *
 * @param int|float $minor
 * @param int       $step
 * @return int|float  a float only on a 32-bit build, past PHP_INT_MAX
 */
function pg_round_to_step($minor, $step)
{
    $step = (int) $step;

    if ($step <= 1) {
        return $minor;
    }

    if (is_float($minor)) {
        if (abs($minor) >= PHP_INT_MAX) {
            return round($minor / $step) * $step;
        }

        $minor = (int) round($minor);
    }

    // Whole numbers: the remainder decides, never a float's last digit.
    $minor = (int) $minor;
    $size = abs($minor);
    $units = intdiv($size, $step) + ((($size % $step) * 2 >= $step) ? 1 : 0);

    return (($minor < 0) ? -1 : 1) * $units * $step;
}

/**
 * An amount summed in decimals (7.99), made whole at the hundredth: sums and
 * differences of such amounts leave a remainder like 1.8E-15, which is above
 * zero although nothing is due. Pure.
 *
 * @param float|int $amount
 * @return float  never the negative zero
 */
function pg_amount_whole($amount)
{
    return round($amount * 100) / 100 + 0.0;
}

/**
 * The shop's own currency, '' where none is set up.
 *
 * @return string  ISO 4217 code
 */
function pg_shop_currency_code()
{
    return defined('BASE_CURRENCY_CODE') ? pg_order_currency_code(BASE_CURRENCY_CODE) : '';
}

/**
 * The smallest unit of the shop's own currency in stored hundredths, the
 * one a gift card or a store credit is kept in (pg_currency_minor_step()).
 *
 * @return int
 */
function pg_shop_money_step()
{
    return pg_currency_minor_step(pg_shop_currency_code());
}

/**
 * An amount a person typed, as a dot-decimal text ("-1234.56"), '' when it
 * has no digit. The rule is told at pg_parse_amount(), which is this text as
 * a number; the text still has the decimals as they were typed. Pure but for
 * the site's separators.
 *
 * @param mixed $value
 * @return string
 */
function pg_amount_typed_figure($value)
{
    $value = trim(str_replace(array("\u{00A0}", ' '), '', is_scalar($value) ? (string) $value : ''));
    $minus = (strpos($value, '-') === 0) ? '-' : '';
    $value = (string) preg_replace('/[^0-9.,]/', '', $value);

    if (strpbrk($value, '0123456789') === false) {
        return '';
    }

    $at = max((int) strrpos($value, '.'), (int) strrpos($value, ','));
    $mark = (strpbrk($value, '.,') === false) ? '' : $value[$at];

    if (($mark !== '') && ((strpos($value, '.') === false) || (strpos($value, ',') === false))) {
        if (substr_count($value, $mark) > 1) {
            $mark = '';
        } elseif ((strlen($value) - $at === 4) && preg_match('/^[1-9][0-9]{0,2}$/', substr($value, 0, $at))) {
            $mark = (pg_number_separators()['decimal'] === $mark) ? $mark : '';
        }
    }

    if ($mark === '') {
        return $minus . str_replace(array('.', ','), '', $value);
    }

    $whole = str_replace(array('.', ','), '', substr($value, 0, $at));

    return rtrim($minus . (($whole === '') ? '0' : $whole) . '.' . substr($value, $at + 1), '.');
}

/**
 * A dot-decimal text in hundredths, a half rounded away from zero on its own
 * digits: 1.255 is 126. As a float, 1.255 * 100 is a little under 125.5, which
 * round() takes to 126 before PHP 8.4 and to 125 since. Pure.
 *
 * @param string $figure  pg_amount_typed_figure(); '' is 0
 * @return float  whole, for the caller to bound before an integer cast
 */
function pg_amount_figure_minor($figure)
{
    if (preg_match('/^(-?)(\d+)(?:\.(\d*))?$/D', (string) $figure, $part) !== 1) {
        return round(((float) $figure) * 100);
    }

    $fraction = str_pad($part[3] ?? '', 3, '0');
    $minor = (float) ($part[2] . substr($fraction, 0, 2)) + (($fraction[2] >= '5') ? 1 : 0);

    return (($part[1] === '-') && ($minor > 0)) ? -$minor : $minor;
}

/**
 * Whether a typed text holds no figure that can be read as one amount: no
 * digit 0 to 9 ("abc"), a digit of another script, or marks that neither
 * group nor part decimals ("1.2.3", "1,234.5.6"). A blank text is not one.
 * Pure.
 *
 * @param mixed $typed
 * @return bool
 */
function pg_amount_typed_unreadable($typed)
{
    $typed = is_scalar($typed) ? trim((string) $typed) : '';

    if ($typed === '') {
        return false;
    }

    if (!preg_match('/[0-9]/', $typed) || preg_match('/(?![0-9])\p{Nd}/u', $typed)) {
        return true;
    }

    $figure = (string) preg_replace('/[^0-9.,]/', '', $typed);

    if (strpbrk($figure, '.,') === false) {
        return false;
    }

    $at = max((int) strrpos($figure, '.'), (int) strrpos($figure, ','));
    $mark = $figure[$at];

    if (substr_count($figure, $mark) < 2) {
        return false;
    }

    // Groups of three, or of two before the last one (1,23,456).
    return (strpbrk($figure, ($mark === '.') ? ',' : '.') !== false)
        || (preg_match('/^\d{1,3}(?:[.,]\d{2,3})*[.,]\d{3}$/D', $figure) !== 1);
}

/**
 * Why an amount typed on the panel is refused: a fraction in a currency
 * without decimals or, with the typed text, a third decimal other than 0 in
 * any currency (pg_money_decimals_refusal()). '' when it can be kept as it
 * was typed, or is the stored one, so a figure from before the rule does not
 * stop the rest of its form from being saved. Plain text.
 *
 * @param string          $label   the box's label
 * @param int|float       $minor   what was typed, in hundredths
 * @param string          $code    the currency it is in
 * @param int|string|null $stored  the amount kept now, null for none
 * @param mixed           $typed   the text of the box; $minor no longer has
 *                                 its third decimal
 * @return string
 */
function pg_money_fraction_refusal($label, $minor, $code, $stored = null, $typed = null)
{
    $refusal = pg_money_decimals_refusal($label, $typed, $code);

    if ($refusal !== '') {
        return $refusal;
    }

    if ((pg_currency_decimals($code) !== 0) || (fmod((float) $minor, 100) == 0)) {
        return '';
    }

    if (is_numeric($stored) && ((float) $stored === (float) $minor)) {
        return '';
    }

    return pg_money_whole_sentence($label, $code);
}

/**
 * The sentence for a fraction in a currency without decimals. Plain text.
 *
 * @param string $label
 * @param string $code
 * @return string
 */
function pg_money_whole_sentence($label, $code)
{
    return lang(array(
        'string' => '{var:1}: {var:2} has no decimals. Enter a whole amount.',
        'vars'   => array($label, pg_currency_name_and_code(get_currency_name_from_code($code), $code)),
    ));
}

/**
 * Why the text of a price box is refused: a third decimal other than 0,
 * which an amount kept in hundredths would lose ("0.085"), or marks that make
 * no amount. The sentence writes the amount as pg_amount_typed_figure() read
 * it, so a mark taken for the other one is seen. '' when nothing is lost.
 * Plain text.
 *
 * @param string $label
 * @param mixed  $typed
 * @param string $code  the currency it is in
 * @return string
 */
function pg_money_decimals_refusal($label, $typed, $code)
{
    if (pg_amount_typed_unreadable($typed)) {
        return lang(array('string' => '{var:1} must be a number.', 'vars' => array($label)));
    }

    if (pg_currency_thousandths($code)) {
        return pg_money_thousandth_refusal($label, $typed, $code);
    }

    $parts = explode('.', pg_amount_typed_figure($typed));
    $fraction = rtrim($parts[1] ?? '', '0');

    if (strlen($fraction) <= 2) {
        return '';
    }

    if (pg_currency_decimals($code) === 0) {
        return pg_money_whole_sentence($label, $code);
    }

    return lang(array(
        'string' => '{var:1}: {var:2} has more than two decimals.',
        'vars'   => array($label, $parts[0] . pg_number_separators()['decimal'] . $fraction),
    ));
}

/**
 * Why an amount typed in a currency counted in thousandths is refused: it
 * has a third decimal other than 0 ("1.255"; "1.250" is taken). The sentence
 * writes the amount as it was read, so a mark taken for the other one is
 * seen. '' for any other amount or currency. Plain text.
 *
 * @param string $label
 * @param mixed  $typed
 * @param string $code
 * @return string
 */
function pg_money_thousandth_refusal($label, $typed, $code)
{
    $figure = pg_currency_thousandths($code) ? pg_amount_typed_figure($typed) : '';
    $parts = explode('.', $figure);
    $fraction = rtrim($parts[1] ?? '', '0');

    if (strlen($fraction) <= 2) {
        return '';
    }

    $mark = pg_number_separators()['decimal'];

    return lang(array(
        'string' => '{var:1}: Pinegrap keeps {var:2} amounts to two decimals: enter {var:3}, not {var:4}.',
        'vars'   => array(
            $label,
            pg_currency_name_and_code(get_currency_name_from_code($code), $code),
            $parts[0] . $mark . substr($fraction, 0, 2),
            $parts[0] . $mark . $fraction,
        ),
    ));
}

/**
 * The refusal of pg_money_fraction_refusal() for a screen that keeps only a
 * code of its errors, about the text of the box or, without it, an example
 * amount. Plain text.
 *
 * @param string $label
 * @param string $code
 * @param mixed  $typed
 * @return string
 */
function pg_money_fraction_sentence($label, $code, $typed = null)
{
    return pg_money_fraction_refusal($label, 1, $code, null, is_scalar($typed) ? $typed : pg_format_number(1.255, 3));
}

/**
 * pg_money_decimals_refusal() for a cell of a file: a plain figure with a
 * point (1.250) is read with that point as its decimal mark whatever the
 * site writes, as pg_products_import_price_read() reads it. '' for a cell that
 * is no amount, which that reader refuses. Plain text.
 *
 * @param string $label
 * @param mixed  $cell
 * @param string $code
 * @return string
 */
function pg_money_cell_refusal($label, $cell, $code)
{
    $cell = is_scalar($cell) ? trim((string) $cell) : '';

    // A workbook writes what a formula gave with all its digits
    // (0.30000000000000004), or as a power: neither is a third decimal.
    if (preg_match('/^\d+(\.\d+)?[eE][+-]?\d+$|^\d+\.\d{9,}$/', $cell) && is_finite((float) $cell)) {
        $cell = sprintf('%.8F', (float) $cell);
    }

    if (preg_match('/^\d+\.\d+$/', $cell)) {
        $cell = str_replace('.', pg_number_separators()['decimal'], $cell);
    }

    return pg_amount_typed_unreadable($cell) ? '' : pg_money_decimals_refusal($label, $cell, $code);
}

/**
 * The sentence that tells the limit where a currency counted in thousandths
 * is chosen. Plain text.
 *
 * @return string
 */
function pg_currency_thousandths_note()
{
    return lang(array(
        'string' => 'Amounts in this currency are kept to two decimals: {var:1} can be entered, {var:2} cannot.',
        'vars'   => array(pg_format_number(1.25, 3), pg_format_number(1.255, 3)),
    ));
}

/**
 * A stored amount as a panel box is filled with it
 * (pg_format_input_amount()), with the decimals it has in its currency.
 *
 * @param int|float|string $minor  hundredths
 * @param string           $code
 * @return string
 */
function pg_money_box($minor, $code)
{
    $amount = (is_numeric($minor) ? (float) $minor : 0.0) / 100;

    return pg_format_input_amount($amount, pg_money_decimals($amount, $code));
}

/**
 * pg_money_mask_attributes() for a box in a currency: one without decimals
 * leaves them out, but still takes them typed, so "12.50" is refused by
 * name and not read as 1250. The others take more decimals than they keep, so
 * a third one is refused by name and not rounded by the box, which is left
 * with two (pgDecimals, backend.src.js); one counted in thousandths
 * always has three.
 *
 * @param string $code
 * @return array  attribute => value
 */
function pg_money_box_mask($code)
{
    $mask = pg_money_mask_attributes(null, pg_currency_thousandths($code) ? 3 : 2);

    if (!pg_currency_thousandths($code)) {
        $mask['data-inputmask-digitsOptional'] = 'true';
        $mask['data-inputmask-digits'] = '6';
        $mask['data-inputmask-pgDecimals'] = (string) pg_currency_decimals($code);
    }

    return $mask;
}

/**
 * pg_money_box_mask() written into a tag, a space before each attribute.
 *
 * @param string $code
 * @return string  HTML
 */
function pg_money_box_mask_html($code)
{
    $html = '';

    foreach (pg_money_box_mask($code) as $name => $value) {
        $html .= ' ' . $name . '="' . h($value) . '"';
    }

    return $html;
}

/**
 * The charged currency and rate an order is written with. A code that is
 * empty or the base one is the base currency: '' and rate 0. Another code
 * takes the rate of the order's day when one is known, else today's, else 0
 * (not known). The rate is a string of eight decimals, as the column keeps
 * it. Pure.
 *
 * @param string $code        the order's currency code
 * @param string $base        BASE_CURRENCY_CODE
 * @param float  $day_rate    base units per unit on the order's day, 0 when none
 * @param float  $today_rate  base units per unit today, 0 when none
 * @return array  array('currency' => string, 'rate' => string)
 */
function pg_order_charged_pair($code, $base, $day_rate, $today_rate)
{
    $code = pg_order_currency_code($code);

    if (($code === '') || ($code === pg_order_currency_code($base))) {
        return array('currency' => '', 'rate' => '0.00000000');
    }

    $rate = ((float) $day_rate > 0) ? (float) $day_rate : (((float) $today_rate > 0) ? (float) $today_rate : 0.0);

    return array('currency' => $code, 'rate' => number_format($rate, 8, '.', ''));
}

/**
 * Whether orders has the charged currency columns yet. Files land before the
 * upgrade, so every reader and writer asks first.
 *
 * @return bool
 */
function pg_order_charged_ready()
{
    return pg_schema_has('orders', 'charged_currency') && pg_schema_has('orders', 'charged_rate');
}

/**
 * Base units one unit of a currency was worth on a day: the dated history
 * (pg_currency_rate(), the latest rate on or before the day). 0 when none
 * is recorded. Read once a request per code and day: the fill asks for
 * the same day for many orders.
 *
 * @param string $code
 * @param string $day   Y-m-d
 * @return float
 */
function pg_order_day_rate($code, $day)
{
    static $rates = array();

    if (!function_exists('pg_currency_rate') || !pg_currency_rates_table_exists()) {
        return 0.0;
    }

    $key = (string) $code . '|' . (string) $day;

    if (!array_key_exists($key, $rates)) {
        $rate = pg_currency_rate($code, $day);
        $rates[$key] = is_array($rate) ? (float) $rate['rate'] : 0.0;
    }

    return $rates[$key];
}

/**
 * Base units one unit of a currency is worth today: the store's own rate
 * (currencies.exchange_rate holds units per base unit, so its reciprocal),
 * else the latest dated rate. 0 when neither is known. Read once a request
 * per code.
 *
 * @param string $code
 * @return float
 */
function pg_order_today_rate($code)
{
    static $rates = array();

    $code = pg_order_currency_code($code);

    if ($code === '') {
        return 0.0;
    }

    if (!array_key_exists($code, $rates)) {
        $rate = 0.0;
        $stored = db_value("SELECT exchange_rate FROM currencies WHERE UPPER(code) = '" . e($code) . "' ORDER BY id LIMIT 1");

        if (is_numeric($stored) && ((float) $stored > 0)) {
            $rate = 1 / (float) $stored;
        } elseif (function_exists('pg_currency_rate_latest') && pg_currency_rates_table_exists()) {
            $latest = pg_currency_rate_latest($code);
            $rate = is_array($latest) ? (float) $latest['rate'] : 0.0;
        }

        $rates[$code] = $rate;
    }

    return $rates[$code];
}

/**
 * The charged currency and rate for an order in a currency on its day
 * (pg_order_charged_pair()), with the rates looked up; null while the
 * columns are not there, so the writer leaves them out.
 *
 * @param string $code        the order's currency code
 * @param int    $order_date  unix time
 * @return array|null
 */
function pg_order_charged_for($code, $order_date)
{
    if (!pg_order_charged_ready()) {
        return null;
    }

    $base = defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : '';
    $code = pg_order_currency_code($code);

    if (($code === '') || ($code === pg_order_currency_code($base))) {
        return pg_order_charged_pair('', $base, 0, 0);
    }

    $day_rate = pg_order_day_rate($code, date('Y-m-d', ((int) $order_date > 0) ? (int) $order_date : time()));

    return pg_order_charged_pair($code, $base, $day_rate, ($day_rate > 0) ? 0 : pg_order_today_rate($code));
}

/**
 * The move to another base currency under way (base_move.php), null when
 * none is. Read once a request.
 *
 * @return array|null
 */
function pg_order_open_move()
{
    static $read = null;
    static $move = null;

    if ($read === null) {
        $read = true;
        $move = function_exists('pg_config_text') ? pg_base_move_decode(pg_config_text('base_currency_move')) : null;
        $move = pg_base_move_is_open($move) ? $move : null;
    }

    return $move;
}

/**
 * An order the move to another base currency has not reached yet
 * (base_move_orders.php), as the move will leave it; any other order as it
 * is. Asks for the move only for an order without a charged currency whose
 * row says which order it is and when it was placed.
 *
 * @param array $order  id, status, order_date, charged_currency
 * @return array
 */
function pg_order_in_move($order)
{
    if (!is_array($order) || !isset($order['id'], $order['status'], $order['order_date'])
        || (pg_order_currency_code(isset($order['charged_currency']) ? $order['charged_currency'] : '') !== '')
        || (pg_order_open_move() === null)) {
        return $order;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_orders.php');

    return pg_base_move_order_read($order, pg_order_open_move());
}

/**
 * The currency an order's amounts are in: its charged currency, the base
 * one when it has none. An old order a move of the base has not reached yet
 * is still in the old base (pg_order_in_move()).
 *
 * @param array  $order  charged_currency
 * @param string $base   BASE_CURRENCY_CODE
 * @return string
 */
function pg_order_amount_currency($order, $base)
{
    $order = pg_order_in_move($order);
    $code = pg_order_currency_code(isset($order['charged_currency']) ? $order['charged_currency'] : '');

    return ($code === '') ? pg_order_currency_code($base) : $code;
}

/**
 * One of an order's amounts in base minor units: as it is when the order is
 * in the base currency, times its rate rounded to the base's smallest unit
 * when it is in another, 0 when that rate is not known. Pure but for pg_order_in_move().
 *
 * @param int    $amount  minor units of the order's currency
 * @param array  $order   charged_currency, charged_rate
 * @param string|null $base  BASE_CURRENCY_CODE when omitted
 * @return int
 */
function pg_order_base_amount($amount, $order, $base = null)
{
    $order = pg_order_in_move($order);
    $base = pg_order_currency_code(($base === null) ? (defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '') : $base);
    $code = pg_order_currency_code(isset($order['charged_currency']) ? $order['charged_currency'] : '');

    if (($code === '') || ($code === $base)) {
        return (int) $amount;
    }

    $rate = isset($order['charged_rate']) ? (float) $order['charged_rate'] : 0.0;

    $step = pg_currency_minor_step($base);

    return ($rate > 0) ? (int) round((int) $amount * $rate / $step) * $step : 0;
}

/**
 * The rate a gift card or store credit balance, which is kept in the base
 * currency, is spent at in an order and given back at: 1.0 for an order in
 * the base currency, the order's own charged_rate (base units one charged
 * unit is worth) for another, null when that rate is 0 or missing. A null
 * rate means no card may pay the order and no refund of it may become
 * credit: taking a base balance as units of another currency would give or
 * take the wrong value. Pure but for pg_order_in_move().
 *
 * @param array       $order  charged_currency, charged_rate
 * @param string|null $base   BASE_CURRENCY_CODE when omitted
 * @return float|null
 */
function pg_order_card_rate($order, $base = null)
{
    $order = pg_order_in_move($order);
    $base = pg_order_currency_code(($base === null) ? (defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '') : $base);
    $code = pg_order_currency_code(isset($order['charged_currency']) ? $order['charged_currency'] : '');

    if (($code === '') || ($code === $base)) {
        return 1.0;
    }

    $rate = isset($order['charged_rate']) ? (float) $order['charged_rate'] : 0.0;
    $move = isset($order['id'], $order['status'], $order['order_date']) ? pg_order_open_move() : null;

    // A third currency's rate is to the old base until the move reaches the
    // order.
    if (($move !== null) && ($rate > 0) && ($base === $move['new']) && ($code !== $move['old'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_balances.php');

        return pg_base_move_third_rate((int) $order['id']);
    }

    return ($rate > 0) ? $rate : null;
}

/**
 * pg_order_card_rate() of an order read from the database. An order that is
 * not found, and a site before the charged currency columns, count as base
 * (1.0). On a shop that moved to another base the order's cards are brought
 * to the new one first (pg_base_move_order_cards_rate()).
 *
 * @param int $order_id
 * @return float|null
 */
function pg_order_card_rate_for($order_id)
{
    if (((int) $order_id <= 0) || !pg_order_charged_ready()) {
        return 1.0;
    }

    // Read now, not as the request first found it: a placed order spends its
    // cards, and this request may have begun before a move.
    if ((string) pg_base_move_read() === '') {
        $order = db_item("SELECT charged_currency, charged_rate FROM orders WHERE id = '" . (int) $order_id . "'");

        return $order ? pg_order_card_rate($order) : 1.0;
    }

    // While the base moves, whether the order was placed before it counts.
    $order = db_item("SELECT id, status, order_date, charged_currency, charged_rate FROM orders WHERE id = '" . (int) $order_id . "'");

    if (!$order) {
        return 1.0;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_balances.php');

    return pg_base_move_order_cards_rate($order, pg_order_card_rate($order));
}

/**
 * A card's base balance in the order's currency, at the order's rate, taken
 * down to the order's minor unit: what the card can pay of the order, never
 * more than it is worth (rounding half up let a card that pays with its
 * whole balance count up to half a unit more). 0 when the rate is not known.
 * Pure.
 *
 * @param int        $base_minor  base minor units
 * @param float|null $rate        pg_order_card_rate()
 * @return int  minor units of the order's currency
 */
function pg_order_card_from_base($base_minor, $rate)
{
    $base_minor = max(0, (int) round((float) $base_minor));

    if ($rate === null) {
        return 0;
    }

    if ((float) $rate === 1.0) {
        return $base_minor;
    }

    // The small margin keeps a quotient that is whole but for float error
    // (35123.4567 / 35.1234567) from losing a unit.
    return ($rate > 0) ? (int) floor($base_minor / (float) $rate + 1e-6) : 0;
}

/**
 * The smallest unit some stored amounts are worked on in: the currency's
 * step (pg_currency_minor_step()) while every one of them is whole in it,
 * else 1. An order or an invoice of a currency without decimals that was
 * charged in hundredths before keeps its own figures. Pure.
 *
 * @param int   $step     the currency's smallest unit in hundredths
 * @param array $amounts  minor units
 * @return int
 */
function pg_money_step_kept($step, $amounts)
{
    $step = max(1, (int) $step);

    if ($step > 1) {
        foreach ((array) $amounts as $amount) {
            if (((int) $amount % $step) !== 0) {
                return 1;
            }
        }
    }

    return $step;
}

/**
 * Why a return's refund with a fraction cannot be given: half a yen cannot
 * be paid back (pg_money_fraction_refusal()). An order charged in hundredths
 * before has a fraction to give back, so it takes one.
 *
 * @param array $plan    pg_return_refund_plan(): order, remaining,
 *                       gift_card_owed, suggested
 * @param int   $amount  minor units of the order's currency
 * @return string  '' when the amount may be given
 */
function pg_return_refund_fraction_refusal($plan, $amount)
{
    $code = pg_order_amount_currency($plan['order'] ?? array(), defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : '');
    $kept = array($plan['remaining'] ?? 0, $plan['gift_card_owed'] ?? 0, $plan['suggested'] ?? 0);

    return (pg_money_step_kept(pg_currency_minor_step($code), $kept) > 1)
        ? pg_money_fraction_refusal(lang('Amount to refund'), $amount, $code)
        : '';
}

/**
 * An amount of the order's currency in base minor units, at the order's
 * rate, taken up to the base minor unit: what a card gives up for it, or
 * what a refund of it is worth as credit. Rounding up is the inverse of
 * pg_order_card_from_base(): the base a card gives for what its balance
 * pays is never above that balance, a refund of that part gives back
 * exactly what was taken, and a refund pays its amount again at the same
 * rate. In a shop whose own currency has no decimals it goes up to the
 * whole unit: $10.05 at 150.5 is a card of 1,513 yen. An order in the
 * shop's own currency is not converted and keeps its figure. null when the
 * rate is not known. Pure.
 *
 * @param int        $order_minor  minor units of the order's currency
 * @param float|null $rate         pg_order_card_rate()
 * @param int        $step         the shop currency's smallest unit in hundredths (pg_shop_money_step())
 * @return int|null  base minor units
 */
function pg_order_card_to_base($order_minor, $rate, $step = 1)
{
    $order_minor = max(0, (int) round((float) $order_minor));

    if (($rate === null) || ($rate <= 0)) {
        return null;
    }

    if ((float) $rate === 1.0) {
        return $order_minor;
    }

    $step = max(1, (int) $step);

    return (int) ceil($order_minor * (float) $rate / $step - 1e-6) * $step;
}

/**
 * One use of a card in an order (applied_gift_cards.amount, in the order's
 * currency) in base minor units, the money the card holds: for a screen or
 * log line that prints it with the base symbol. As it is for a base order
 * and when the order's rate is not known. Pure but for the shop's currency.
 *
 * @param int   $amount  minor units of the order's currency
 * @param array $order   charged_currency, charged_rate
 * @return int
 */
function pg_order_card_amount_in_base($amount, $order)
{
    $base = pg_order_card_to_base($amount, pg_order_card_rate($order), pg_shop_money_step());

    return ($base === null) ? max(0, (int) round((float) $amount)) : $base;
}

/**
 * The orders columns pg_order_card_amount_in_base() reads, for a SELECT
 * that joins orders under $table: '' before the columns exist.
 *
 * @param string $table
 * @return string  SQL starting with a comma, or ''
 */
function pg_order_card_rate_select_sql($table = 'orders')
{
    return pg_order_charged_ready() ? ', ' . $table . '.charged_currency, ' . $table . '.charged_rate' : '';
}

/**
 * What one applied card is asked for at redemption: in the order's currency
 * the part of what is still to redeem its balance covers, and in base the
 * amount taken off its balance for it, never more than the balance read at
 * checkout. Pure.
 *
 * @param int        $remaining    still to redeem, minor units of the order's currency
 * @param int        $old_balance  the card's balance at checkout, base minor units
 * @param float|null $rate         pg_order_card_rate()
 * @param int        $step         the shop currency's smallest unit in hundredths (pg_shop_money_step())
 * @return array  order, base
 */
function pg_order_card_take($remaining, $old_balance, $rate, $step = 1)
{
    $old_balance = max(0, (int) round((float) $old_balance));
    $order = min(max(0, (int) $remaining), pg_order_card_from_base($old_balance, $rate));
    $base = pg_order_card_to_base($order, $rate, $step);

    return array('order' => $order, 'base' => ($base === null) ? 0 : min($old_balance, $base));
}

/**
 * What a card gave in the order's currency once its base balance was taken:
 * the whole amount asked when it gave the whole base asked, else what the
 * base it gave is worth, never more than the amount asked. Pure.
 *
 * @param array      $take   pg_order_card_take()
 * @param int        $taken  base minor units the card gave
 * @param float|null $rate   pg_order_card_rate()
 * @return int  minor units of the order's currency
 */
function pg_order_card_given($take, $taken, $rate)
{
    $taken = max(0, (int) $taken);

    if ($taken >= (int) $take['base']) {
        return (int) $take['order'];
    }

    return min((int) $take['order'], pg_order_card_from_base($taken, $rate));
}

/**
 * pg_order_base_amount() in SQL, for an expression over one order's amounts
 * (orders.total, or orders.total - orders.tax). The expression is returned
 * as it is while the columns are not there, which counts every order as
 * base, as before. Pure.
 *
 * @param string $expr   SQL over the order's amounts
 * @param string $base   BASE_CURRENCY_CODE
 * @param bool   $ready  pg_order_charged_ready()
 * @param string $table  the orders table's name or alias in the query
 * @return string  SQL
 */
function pg_order_base_sql_build($expr, $base, $ready, $table = 'orders')
{
    if (!$ready) {
        return (string) $expr;
    }

    $table = (string) preg_replace('/[^a-z0-9_]/i', '', (string) $table);
    $base = pg_order_currency_code($base);
    $codes = ($base === '') ? "''" : "'', '" . $base . "'";
    $step = pg_currency_minor_step($base);

    return "(CASE WHEN " . $table . ".charged_currency IN (" . $codes . ") THEN (" . $expr . ")"
        . " WHEN " . $table . ".charged_rate > 0 THEN ROUND((" . $expr . ") * " . $table . ".charged_rate" . (($step > 1) ? ' / ' . $step . ') * ' . $step : ')')
        . " ELSE 0 END)";
}

/**
 * An expression over one order's amounts in base minor units, for a sum:
 * SUM(pg_order_base_sql('orders.total')).
 *
 * @param string $expr
 * @param string $table  the orders table's name or alias in the query
 * @return string  SQL
 */
function pg_order_base_sql($expr, $table = 'orders')
{
    return pg_order_base_sql_build($expr, defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '', pg_order_charged_ready(), $table);
}

/**
 * A line's amount in SQL when the line was charged with its order, else 0:
 * pg_order_line_charged_today() on the order's own day, for a sum of sales
 * over placed orders. A recurring line that starts later took no money with
 * the order and stands in none of its figures.
 *
 * @param string    $expr          SQL over one line's amounts
 * @param int       $from          the oldest order the query reads, 0 for all
 * @param string    $items         the order_items table's name or alias
 * @param string    $orders        the orders table's name or alias
 * @param bool|null $clearcommerce the gateway charges recurring lines itself;
 *                                 null reads the store's gateway
 * @return string  SQL
 */
function pg_order_line_charged_sql($expr, $from, $items = 'order_items', $orders = 'orders', $clearcommerce = null)
{
    if ($clearcommerce === null) {
        $clearcommerce = defined('ECOMMERCE_CREDIT_DEBIT_CARD') && (ECOMMERCE_CREDIT_DEBIT_CARD == true)
            && defined('ECOMMERCE_PAYMENT_GATEWAY') && (ECOMMERCE_PAYMENT_GATEWAY == 'ClearCommerce');
    }

    $later = $items . ".recurring_payment_period <> ''";

    if (!$clearcommerce) {
        // The order's day in the site's own time: the clock changes of the
        // last five years are enough, an older order reads at most an hour off.
        $day = pg_site_time_sql($orders . '.order_date', '%Y-%m-%d', max((int) $from, time() - 5 * 366 * 86400), time());
        $later .= ' AND ' . $items . '.recurring_start_date > ' . $day;
    }

    return '(CASE WHEN ' . $later . ' THEN 0 ELSE ' . $expr . ' END)';
}

/**
 * The symbol and suffix an amount in a currency is written with: the base
 * symbol for the base currency, the currency's own symbol when the store
 * lists one, else no symbol and the code after the figure. Pure.
 *
 * @param string $code         the amount's currency
 * @param string $base         BASE_CURRENCY_CODE
 * @param string $base_symbol  BASE_CURRENCY_SYMBOL
 * @param array  $symbols      code => symbol from currencies
 * @return array  array('symbol' => string, 'suffix' => string, 'code' => string)
 */
function pg_order_money_parts($code, $base, $base_symbol, $symbols)
{
    $code = pg_order_currency_code($code);
    $base = pg_order_currency_code($base);

    if (($code === '') || ($code === $base)) {
        return array('symbol' => (string) $base_symbol, 'suffix' => '', 'code' => $base);
    }

    if (isset($symbols[$code]) && (trim((string) $symbols[$code]) !== '')) {
        return array('symbol' => (string) $symbols[$code], 'suffix' => '', 'code' => $code);
    }

    return array('symbol' => '', 'suffix' => ' ' . $code, 'code' => $code);
}

/**
 * One of an order's amounts as a screen prints it, in the currency the
 * order is kept in, never converted: the symbol, the figure, the code after
 * it when the store lists no symbol. Plain text the caller escapes.
 *
 * @param array  $order        charged_currency
 * @param int    $amount       minor units of the order's currency
 * @param string $base_symbol  written for the base currency, '' the store's
 *                             own; an order in another currency keeps its own
 * @return string
 */
function pg_order_money($order, $amount, $base_symbol = '')
{
    static $symbols = null;

    $base = defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : '';
    $code = pg_order_amount_currency($order, $base);

    if (($symbols === null) && ($code !== pg_order_currency_code($base))) {
        $symbols = array();

        foreach ((array) db_items("SELECT code, symbol FROM currencies") as $row) {
            $symbols[pg_order_currency_code($row['code'])] = (string) $row['symbol'];
        }
    }

    if ((string) $base_symbol === '') {
        $base_symbol = defined('BASE_CURRENCY_SYMBOL') ? (string) BASE_CURRENCY_SYMBOL : '';
    }

    $parts = pg_order_money_parts($code, $base, $base_symbol, (array) $symbols);

    return pg_money_text(((int) $amount) / 100, $parts['symbol'], $parts['suffix'], $parts['code']);
}

/**
 * The symbol, suffix and code a panel screen writes an order's amounts with,
 * ready for HTML: pg_format_money($major, $money['symbol'], $money['suffix'],
 * $money['code']). The
 * base symbol as stored (an entity prints as its glyph) for an order in the
 * base currency, the order's currency symbol, else its code after the figure.
 * Read once a request.
 *
 * @param array $order  charged_currency
 * @return array  array('symbol' => string, 'suffix' => string, 'code' => string)
 */
function pg_order_money_symbol($order)
{
    static $symbols = null;

    $base = defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : '';
    $code = pg_order_amount_currency($order, $base);

    if (($symbols === null) && ($code !== pg_order_currency_code($base))) {
        $symbols = array();

        foreach ((array) db_items("SELECT code, symbol FROM currencies") as $row) {
            $symbols[pg_order_currency_code($row['code'])] = (string) $row['symbol'];
        }
    }

    $parts = pg_order_money_parts($code, $base, defined('BASE_CURRENCY_SYMBOL') ? (string) BASE_CURRENCY_SYMBOL : '', (array) $symbols);

    return array('symbol' => $parts['symbol'], 'suffix' => h($parts['suffix']), 'code' => $parts['code']);
}

/**
 * An order's total as an order history prints it, HTML: in the currency the
 * order is kept in (pg_order_money_symbol()), so a market's order reads in
 * its own currency; an order in the base currency as prepare_amount()
 * writes it.
 *
 * @param array      $order  total in major units, charged_currency
 * @param array|null $money  symbol, suffix (ready for HTML), code; null reads
 *                           pg_order_money_symbol($order)
 * @return string
 */
function pg_order_total_html($order, $money = null)
{
    if (!is_array($money)) {
        $money = pg_order_money_symbol($order);
    }

    return pg_format_money(isset($order['total']) ? $order['total'] : 0, $money['symbol'], $money['suffix'], $money['code'] ?? null);
}

/**
 * How the site's order screens print while an order kept in another currency
 * than the base is drawn: its amounts as they are (rate 1), its currency's
 * symbol and its code after the figure. null for an order in the base
 * currency, which keeps the visitor's display currency as before. Pure.
 *
 * @param array  $order    charged_currency
 * @param string $base     BASE_CURRENCY_CODE
 * @param array  $symbols  code => symbol from currencies
 * @return array|null  code, symbol, suffix, rate
 */
function pg_order_display_for($order, $base, $symbols)
{
    $code = pg_order_currency_code(isset($order['charged_currency']) ? $order['charged_currency'] : '');

    if (($code === '') || ($code === pg_order_currency_code($base))) {
        return null;
    }

    return array(
        'code'   => $code,
        'symbol' => isset($symbols[$code]) ? trim((string) $symbols[$code]) : '',
        'suffix' => ' ' . $code,
        'rate'   => 1.0,
    );
}

/**
 * The display in force (pg_order_display_for()), null when none. $set
 * replaces it: false clears it, an array sets it.
 *
 * @param array|false|null $set
 * @return array|null
 */
function pg_order_display($set = null)
{
    static $display = null;

    if ($set === false) {
        $display = null;
    } elseif (is_array($set)) {
        $display = $set;
    }

    return $display;
}

/**
 * Whether a site's screen prints an order's amounts as they are kept: an
 * order in another currency than the base, a market's order, and any order
 * a visitor in a market reads. Such a visitor's prices are converted at
 * today's rate and rounded one by one by the market's rule, so an order's
 * lines no longer added up to its total, nor the total to what was charged.
 * Else (an order in base, no market) the amounts are shown in the currency
 * the visitor picked. Pure.
 *
 * @param array  $row            charged_currency and, when read, market_id
 * @param string $base           base currency code
 * @param bool   $market_pricing pg_market_pricing()
 * @return bool
 */
function pg_order_prints_as_kept($row, $base, $market_pricing)
{
    return $market_pricing || !empty($row['market_id']) || (pg_order_display_for((array) $row, $base, array()) !== null);
}

/**
 * What pg_order_prints_as_kept() and pg_order_money() ask of an order, for a
 * screen that did not read the columns itself. An order the move to another
 * base currency has not reached yet names its old currency already
 * (pg_order_in_move()). One query an order a request.
 *
 * @param int $order_id
 * @return array  charged_currency ('' base) and market_id (0 none)
 */
function pg_order_kept_in($order_id)
{
    static $kept = array();
    $order_id = (int) $order_id;

    if ($order_id < 1) {
        return array('charged_currency' => '', 'market_id' => 0);
    }

    if (!isset($kept[$order_id])) {
        $columns = array_merge(pg_order_charged_ready() ? array('charged_currency') : array(), pg_schema_has('orders', 'market_id') ? array('market_id') : array());
        $row = $columns ? db_item("SELECT id, status, order_date, " . implode(', ', $columns) . " FROM orders WHERE id = '" . $order_id . "' LIMIT 1") : array();
        $row = pg_order_in_move($row);
        $kept[$order_id] = array(
            'charged_currency' => isset($row['charged_currency']) ? (string) $row['charged_currency'] : '',
            'market_id'        => isset($row['market_id']) ? (int) $row['market_id'] : 0,
        );
    }

    return $kept[$order_id];
}

/**
 * Starts drawing an order on the site: until pg_order_display_end(), the
 * site's money functions (prepare_price_for_output(), pg_visitor_amount(),
 * pg_visitor_money()) print that order's amounts in its own currency when it
 * is kept in another than the base. Reads the order's currency by id; one
 * the move to another base currency has not reached yet prints in the old
 * base (pg_order_in_move()).
 *
 * @param int $order_id
 * @return array|null  the display before, for pg_order_display_end()
 */
function pg_order_display_begin($order_id)
{
    $before = pg_order_display();

    if (!pg_order_charged_ready() || ((int) $order_id < 1)) {
        return $before;
    }

    $market = pg_schema_has('orders', 'market_id');
    $row = pg_order_in_move(db_item("SELECT id, status, order_date, charged_currency" . ($market ? ", market_id" : "") . " FROM orders WHERE id = '" . (int) $order_id . "' LIMIT 1"));
    $code = pg_order_currency_code(isset($row['charged_currency']) ? $row['charged_currency'] : '');
    $base = defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : '';

    if (($code === '') || ($code === pg_order_currency_code($base))) {
        // Printed as it is, never rounded again by the market.
        if (is_array($row) && pg_order_prints_as_kept($row, $base, pg_market_pricing())) {
            pg_order_display(array(
                'code'   => pg_order_currency_code($base),
                'symbol' => defined('BASE_CURRENCY_SYMBOL') ? (string) BASE_CURRENCY_SYMBOL : '',
                'suffix' => '',
                'rate'   => 1.0,
            ));
        }

        return $before;
    }

    $symbol = (string) db_value("SELECT symbol FROM currencies WHERE UPPER(code) = '" . e($code) . "' ORDER BY id LIMIT 1");
    $display = pg_order_display_for(array('charged_currency' => $code), $base, array($code => $symbol));
    pg_order_display(($display === null) ? false : $display);

    return $before;
}

/**
 * Ends what pg_order_display_begin() started, back to the display before.
 *
 * @param array|null $before
 * @return void
 */
function pg_order_display_end($before)
{
    pg_order_display(is_array($before) ? $before : false);
}

/**
 * The price an order page strikes through beside a line an offer lowered:
 * the product's price, null when there is none to print and the line's own
 * price stands alone. products.price is a base figure and an order keeps no
 * other, so an order in another currency has none. Pure.
 *
 * @param int|float|string $product_minor products.price
 * @param int|float|string $line_minor    order_items.price
 * @param bool             $discounted    an offer lowered the line
 * @param bool             $own_currency  the order is kept in another currency than the base
 * @return int|null
 */
function pg_order_line_was_minor_for($product_minor, $line_minor, $discounted, $own_currency)
{
    if (!$discounted || $own_currency) {
        return null;
    }

    return (int) round((float) $product_minor);
}

/**
 * A placed order's line price as its pages print it, inside
 * pg_order_display_begin(): the price before the offer and the line's.
 *
 * @param int|float|string $product_minor
 * @param int|float|string $line_minor
 * @param bool             $discounted
 * @param string           $format        html or plain_text
 * @param bool             $entity        whether the symbol may be an entity
 * @return string
 */
function pg_order_line_price_output($product_minor, $line_minor, $discounted, $format, $entity = true)
{
    $display = pg_order_display();
    $base = pg_order_currency_code(defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : '');
    $was = pg_order_line_was_minor_for($product_minor, $line_minor, $discounted, ($display !== null) && ($display['code'] !== $base));

    return prepare_price_for_output(($was === null) ? $line_minor : $was, $was !== null, $line_minor, $format, true, $entity);
}

/**
 * Whether a site's order screen converts its amounts into the visitor's
 * currency, and so adds the base total charged beside them: never while an
 * order kept in its own currency is drawn.
 *
 * @return bool
 */
function pg_order_display_converts()
{
    return (pg_order_display() === null)
        && defined('VISITOR_CURRENCY_CODE') && defined('BASE_CURRENCY_CODE')
        && (VISITOR_CURRENCY_CODE != BASE_CURRENCY_CODE);
}

/**
 * Whether the fill gives an order read from the table its charged currency:
 * a marketplace order still without one whose currency code is another
 * currency than the base. Pure.
 *
 * @param array  $row   type, currency_code, charged_currency
 * @param string $base  BASE_CURRENCY_CODE
 * @return bool
 */
function pg_order_currency_fill_needs($row, $base)
{
    if (!isset($row['type']) || ((string) $row['type'] !== 'marketplace')) {
        return false;
    }

    if (pg_order_currency_code(isset($row['charged_currency']) ? $row['charged_currency'] : '') !== '') {
        return false;
    }

    $code = pg_order_currency_code(isset($row['currency_code']) ? $row['currency_code'] : '');

    return ($code !== '') && ($code !== pg_order_currency_code($base));
}

/**
 * The fill's place as kept in config_text: the last order id read, and
 * whether it is through. Pure.
 *
 * @param string $text  JSON, '' for a fill not started
 * @return array  after, done
 */
function pg_order_currency_fill_cursor($text)
{
    $cursor = json_decode((string) $text, true);
    $cursor = is_array($cursor) ? $cursor : array();

    return array(
        'after' => max(0, isset($cursor['after']) ? (int) $cursor['after'] : 0),
        'done'  => !empty($cursor['done']),
    );
}

/**
 * The fill's place after a batch: on past the last id while the batch was
 * full, through when it was shorter. Pure.
 *
 * @param array $cursor   pg_order_currency_fill_cursor()
 * @param int   $last_id  the last id the batch read
 * @param int   $read     how many rows it read
 * @param int   $batch    how many it asked for
 * @return array  after, done
 */
function pg_order_currency_fill_next($cursor, $last_id, $read, $batch)
{
    return array(
        'after' => max((int) $cursor['after'], (int) $last_id),
        'done'  => ((int) $read < (int) $batch),
    );
}

/**
 * Gives the marketplace orders written before the charged currency columns
 * their currency and the rate of their day (2026.11.0, 11.0.283), from the
 * general job, for at most $seconds a run: the orders read by id a batch at
 * a time, the place kept in config_text after every batch, so the next run
 * goes on where this one stopped. Once through, the marker says so and a
 * run reads nothing more. An order that has a charged currency is never
 * written again, so a run twice changes nothing. Waits for the columns, and
 * for a move to another base currency: an order still without its currency
 * then gets it from the move, and the old base's rates are not today's.
 *
 * @param float $seconds
 * @return array  the cursor as left (pg_order_currency_fill_cursor())
 */
function pg_order_currency_fill_run($seconds = PG_ORDER_CURRENCY_FILL_SECONDS)
{
    $cursor = pg_order_currency_fill_cursor(pg_config_text('order_currency_fill'));

    if ($cursor['done'] || !pg_schema_has('config_text') || !pg_order_charged_ready()) {
        return $cursor;
    }

    if (pg_base_move_is_open(pg_base_move_decode((string) pg_base_move_read()))) {
        return $cursor;
    }

    $base = defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : '';
    $started = microtime(true);

    while (!$cursor['done'] && ((microtime(true) - $started) < (float) $seconds)) {
        // A failed read stops the run without moving the place: an empty
        // answer would otherwise end the fill.
        $result = db_q("SELECT id, type, order_date, currency_code, charged_currency FROM orders
            WHERE id > ? ORDER BY id LIMIT " . (int) PG_ORDER_CURRENCY_FILL_BATCH, array((int) $cursor['after']));

        if (!($result instanceof mysqli_result)) {
            break;
        }

        $rows = array();

        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = $row;
        }

        $last = (int) $cursor['after'];

        foreach ($rows as $row) {
            $last = (int) $row['id'];

            if (!pg_order_currency_fill_needs($row, $base)) {
                continue;
            }

            $pair = pg_order_charged_for($row['currency_code'], (int) $row['order_date']);

            if (($pair === null) || ($pair['currency'] === '')) {
                continue;
            }

            db("UPDATE orders SET
                    charged_currency = '" . e($pair['currency']) . "',
                    charged_rate = '" . e($pair['rate']) . "'
                WHERE id = '" . (int) $row['id'] . "' AND charged_currency = ''");
        }

        $cursor = pg_order_currency_fill_next($cursor, $last, count($rows), PG_ORDER_CURRENCY_FILL_BATCH);

        pg_config_text_save('order_currency_fill', (string) json_encode($cursor['done'] ? array('done' => 1) : $cursor));
    }

    return $cursor;
}
