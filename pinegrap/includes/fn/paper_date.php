<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The date on a paper (an invoice, a quote, a printed order). 03/04/2026 is
 * 3 April to one reader and 4 March to another: where the paper's language
 * writes day and month in another order than the site does, the month is
 * written as a word, "3 April 2026". Where the two agree the paper keeps the
 * date it always had. Loaded by the files that ask it, not by functions.php.
 *
 * Only what a person reads: a date in an e-document's XML, an export or the
 * API never comes from here.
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
 * Which of day and month a date() pattern writes first. Pure.
 *
 * @param string $pattern  'j.n.Y', 'n/j/Y', 'Y-m-d'
 * @return string  'day_month' or 'month_day'; '' for a pattern that starts
 *                 with the year, which nobody reads the wrong way round
 */
function pg_paper_date_order($pattern)
{
    if (!preg_match('/[djmnFMyY]/', (string) $pattern, $first) || (strtolower($first[0]) === 'y')) {
        return '';
    }

    return in_array($first[0], array('d', 'j'), true) ? 'day_month' : 'month_day';
}

/**
 * The order a language writes its dates in: the format the site gave the
 * language the request is translated into, else the software's own catalogue,
 * else the known languages'.
 *
 * @param string $language
 * @return string  'day_month', 'month_day' or '' (year first, or not known)
 */
function pg_paper_date_language_order($language)
{
    $language = (string) $language;
    $own = pg_tr_locale('date');

    if ($own !== '') {
        return pg_paper_date_order($own);
    }

    $catalog = pg_software_language_catalog();

    if (isset($catalog[$language])) {
        return (string) $catalog[$language]['date_format'];
    }

    pg_tr_load();
    $known = pg_tr_known_languages();

    return isset($known[$language]) ? pg_paper_date_order((string) $known[$language][4]) : '';
}

/**
 * The months' names in the language lang() answers in now, or none when it
 * has no word for them: an English month in an Italian line helps nobody.
 *
 * @param string $language
 * @return array  English name => name
 */
function pg_paper_date_months($language)
{
    $months = array();

    for ($number = 1; $number <= 12; $number++) {
        $months[date('F', mktime(12, 0, 0, $number, 1, 2026))] = (string) get_month_name_from_number(sprintf('%02d', $number));
    }

    return (($language !== 'en') && ($months === array_combine(array_keys($months), array_keys($months)))) ? array() : $months;
}

/**
 * A day on a paper with its month as a word, or '' when the paper writes it
 * as it always did: the caller then goes on with its own format. The day
 * stands first, in the language's own form ("3. April 2026", "3 de abril de
 * 2026"): with the month as a word either order is read right.
 *
 * @param string      $value     Y-m-d, or Y-m-d H:i:s
 * @param string      $type      'date' or 'date and time'
 * @param string|null $language  the paper's; the one lang() answers in when null
 * @param string|null $site      'day_month' or 'month_day'; DATE_FORMAT when null
 * @return string
 */
function pg_paper_date($value, $type = 'date', $language = null, $site = null)
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})/', (string) $value, $parts) || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
        return '';
    }

    $language = ($language === null) ? (string) lang(array('info' => true)) : (string) $language;
    $site = ($site === null) ? ((defined('DATE_FORMAT') && (DATE_FORMAT !== 'month_day')) ? 'day_month' : 'month_day') : (string) $site;
    $order = pg_paper_date_language_order($language);

    if (($order === '') || ($order === $site)) {
        return '';
    }

    $months = pg_paper_date_months($language);
    $time = strtotime((string) $value);

    if (($months === array()) || ($time === false)) {
        return '';
    }

    // The long pattern without its weekday.
    $pattern = preg_replace('/^l,? /', '', pg_date_pattern('long', 'day_month', true, $language));
    $date = strtr(date($pattern, $time), $months);

    if ($type === 'date') {
        return $date;
    }

    // The clock the paper's date and time has anyway, behind its day.
    $clock = substr(pg_sw_default_date_format('date and time'), strlen(pg_sw_default_date_format('date')));

    return $date . date($clock, $time);
}
