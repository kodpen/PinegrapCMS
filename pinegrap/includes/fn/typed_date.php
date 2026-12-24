<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * How a date a person types is read: the one reader of the Workspace's
 * commands, of the date fields of its forms and API routes, of a Data table's
 * filter and of the search of invoices and quotes. 01/08 is a day in the
 * site's date order, the same one everywhere. A file's cells have a reader of
 * their own (includes/fn/import_cell.php), as one file has one order.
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
 * The site's date order (Site Settings > General > Date and Time), as the
 * reader takes it.
 *
 * @return string 'month_day' or 'day_month'
 */
function pg_typed_date_site_order()
{
    return (defined('DATE_FORMAT') && (DATE_FORMAT === 'month_day')) ? 'month_day' : 'day_month';
}

/**
 * A typed text with the digits of other scripts (Arabic-Indic, Persian,
 * Devanagari, Bengali, Thai, full width) as 0-9, a full-width slash or stop
 * as the plain one, and without the marks that only set a direction. Pure.
 *
 * @param mixed $text
 * @return string
 */
function pg_typed_date_fold($text)
{
    static $map = null;

    if ($map === null) {
        $map = array("\u{200E}" => '', "\u{200F}" => '', "\u{061C}" => '', "\u{FF0F}" => '/', "\u{FF0E}" => '.');
        $scripts = array('٠١٢٣٤٥٦٧٨٩', '۰۱۲۳۴۵۶۷۸۹', '०१२३४५६७८९', '০১২৩৪৫৬৭৮৯', '๐๑๒๓๔๕๖๗๘๙', '０１２３４５６７８９');

        foreach ($scripts as $digits) {
            foreach (preg_split('//u', $digits, -1, PREG_SPLIT_NO_EMPTY) as $value => $digit) {
                $map[$digit] = (string) $value;
            }
        }
    }

    return strtr((string) $text, $map);
}

/**
 * The parts of a typed date, or null when the text is none. Pure.
 *
 * - The year first is read on every site: 2027-01-08, 2027/01/08,
 *   2027.01.08. (with dots two digits each, or a space or a closing dot:
 *   2026.11.1 is a version).
 * - A slash, or a dash beside a year of four digits, is read in $date_format;
 *   a dot is day first on every site.
 * - What fits only the other order is taken in it (13/08 on a month-first
 *   site). With dots that takes a year of four digits (12.31.2026): 1.30 is a
 *   price. 24/7 and 7/24 are not turned round, they mean "round the clock".
 * - A dash without a year of four digits separates no date: 15.12-18.12 is a
 *   range.
 * - A year of two digits is 20xx.
 *
 * @param mixed  $text
 * @param string $date_format DATE_FORMAT: month_day or day_month
 * @return array|null year (int, null when none was typed), month, day,
 *                    turned (bool: read in the other order than its own)
 */
function pg_typed_date_parts($text, $date_format)
{
    $text = trim(pg_typed_date_fold($text));

    if (preg_match('/^([0-9]{4})([-\/])([0-9]{1,2})\2([0-9]{1,2})$/D', $text, $match)
        || preg_match('/^([0-9]{4})(\.)([0-9]{2})\.([0-9]{2})\.?$/D', $text, $match)
        || preg_match('/^([0-9]{4})(\.) ?([0-9]{1,2})\. ?([0-9]{1,2})\.$/D', $text, $match)) {
        return checkdate((int) $match[3], (int) $match[4], (int) $match[1])
            ? array('year' => (int) $match[1], 'month' => (int) $match[3], 'day' => (int) $match[4], 'turned' => false) : null;
    }

    if (!preg_match('/^([0-9]{1,2})(\/)([0-9]{1,2})(?:\/([0-9]{4}|[0-9]{2}))?$/D', $text, $match)
        && !preg_match('/^([0-9]{1,2})(-)([0-9]{1,2})-([0-9]{4})$/D', $text, $match)
        && !preg_match('/^([0-9]{1,2})(\.) ?([0-9]{1,2})(?:\. ?([0-9]{4}|[0-9]{2}))?\.?$/D', $text, $match)) {
        return null;
    }

    $first = (int) $match[1];
    $second = (int) $match[3];
    $typed_year = $match[4] ?? '';
    $year = ($typed_year === '') ? null : (int) $typed_year + ((strlen($typed_year) === 2) ? 2000 : 0);
    // Without a year, 29 February is a day: some year has it.
    $check_year = ($year === null) ? 2000 : $year;
    $dots = ($match[2] === '.');
    $month_first = !$dots && ($date_format === 'month_day');

    if ($dots) {
        $may_turn = (strlen($typed_year) === 4);
    } else {
        $may_turn = ($year !== null) || !in_array(array($first, $second), array(array(24, 7), array(7, 24)), true);
    }

    foreach ($may_turn ? array(false, true) : array(false) as $turned) {
        list($month, $day) = ($month_first !== $turned) ? array($first, $second) : array($second, $first);

        if (checkdate($month, $day, $check_year)) {
            return array('year' => $year, 'month' => $month, 'day' => $day, 'turned' => $turned);
        }
    }

    return null;
}

/**
 * A typed date with its year as Y-m-d, or '' for a text that is no date or
 * has no year. Pure.
 *
 * @param mixed  $text
 * @param string $date_format DATE_FORMAT: month_day or day_month
 * @return string
 */
function pg_typed_date($text, $date_format)
{
    $parts = pg_typed_date_parts($text, $date_format);

    return (($parts !== null) && ($parts['year'] !== null)) ? sprintf('%04d-%02d-%02d', $parts['year'], $parts['month'], $parts['day']) : '';
}

/**
 * The order two dates typed together are read in: the site's, or the other
 * one when a side fits only that and both can be read in it, as one hand
 * writes both (30/12 and 2/1 on a month-first site are 30 December and
 * 2 January). Pure.
 *
 * @param string $first
 * @param string $last
 * @param string $date_format DATE_FORMAT: month_day or day_month
 * @return string month_day or day_month
 */
function pg_typed_date_pair_order($first, $last, $date_format)
{
    $from = pg_typed_date_parts($first, $date_format);
    $to = pg_typed_date_parts($last, $date_format);

    if (($from === null) || ($to === null) || (!$from['turned'] && !$to['turned'])) {
        return $date_format;
    }

    $other = ($date_format === 'month_day') ? 'day_month' : 'month_day';
    $from = pg_typed_date_parts($first, $other);
    $to = pg_typed_date_parts($last, $other);

    return (($from !== null) && ($to !== null) && !$from['turned'] && !$to['turned']) ? $other : $date_format;
}
