<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * How a file's cell is read as a date, a time or a number: the one reader of
 * the Data tables' file import (includes/workspace/wtable_import.php) and of
 * Import Submitted Forms (submitted_form_import.php). Each import turns the
 * answer into what its own store keeps; the formula guard an export puts on
 * a cell comes off before, with pg_csv_formula_unguard(). A workbook's own
 * dates arrive here as ISO text, already counted by the sheet reader. And how
 * a text cell is compared with the stored text (pg_import_line_ends_kept()).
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
 * A date as written in a file, with an optional time after a space or a T:
 * 2026-10-29, 2026/10/29, and day, month and year in the site's order
 * (DATE_FORMAT) with any separator pg_date_input_iso() takes. Null when it
 * is no real date, or what follows it is no time. Pure.
 *
 * @param mixed $text
 * @return array|null date (YYYY-MM-DD), time (HH:MM, '' for none)
 */
function pg_import_cell_date($text)
{
    $text = trim((string) $text);
    $iso = function ($date) {
        return pg_date_input_iso(preg_replace('#^([0-9]{4})[-/]([0-9]{1,2})[-/]([0-9]{1,2})$#', '$1-$2-$3', $date));
    };

    $date = $iso($text);

    if ($date !== '') {
        return array('date' => $date, 'time' => '');
    }

    if (!preg_match('/^(\S+?)(?:T|\s+)([0-9].*)$/u', $text, $parts)) {
        return null;
    }

    $date = $iso($parts[1]);
    $time = pg_import_cell_time($parts[2]);

    return (($date === '') || ($time === null)) ? null : array('date' => $date, 'time' => $time);
}

/**
 * The line an import prints before it saves, when it reads dates: the site's
 * order of day and month, and which day 05/04/2026 is in it, the month in
 * words. The example is read by pg_import_cell_date() itself, or by the
 * import's own reader, so the line says what the cells get. Pure but for
 * DATE_FORMAT and lang().
 *
 * @param string        $written 5 April or 4 May 2026 as the file writes it
 * @param callable|null $read    the cell => YYYY-MM-DD, for an import that
 *                               does not read with pg_import_cell_date()
 * @return string plain text
 */
function pg_import_cell_date_order_text($written = '05/04/2026', $read = null)
{
    $date = ($read === null) ? pg_import_cell_date($written)['date'] : $read($written);
    $day = strtotime($date . ' 12:00:00');

    return lang(array(
        'string' => (date('n', $day) === '4') ? 'Dates are read day first: {var:1} is {var:2}.' : 'Dates are read month first: {var:1} is {var:2}.',
        'vars'   => array($written, pg_date_day_month($day, true)),
    ));
}

/**
 * A time of day as written in a file, as HH:MM: 17:05, 17:05:30, 5:05 PM,
 * and a 12-hour time with the zone the panel's exports write after it
 * (pg_csv_export_time()). A workbook's time alone written as a date stands on
 * the sheet reader's day 0, 1899-12-30, which is left out. Null for
 * anything else; two times ("5:00 PM - 6:00 PM") are not one. Pure.
 *
 * @param mixed $text
 * @return string|null
 */
function pg_import_cell_time($text)
{
    $text = preg_replace('/^1899-12-30 (?=[0-9])/', '', trim((string) $text));

    if ((pg_time_24_hour_parts($text) === null)
        && !preg_match('/^[0-9]{1,2}:[0-9]{1,2}(?::[0-9]{1,2})? (?i:AM|PM)(?: (?:[A-Z]{2,5}|[-+][0-9]{2}(?::?[0-9]{2})?))?$/', $text)) {
        return null;
    }

    return validate_time($text) ? (string) prepare_form_data_for_input($text, 'time') : null;
}

/**
 * A number as written in a file, in machine form ("1234.5"), or null.
 * Spaces (the no-break and the thin ones French figures are grouped with
 * too), the Swiss apostrophe, typed or typographic, and a thousands separator
 * are dropped, but a mark before a space
 * separates the numbers of a list, which is no number; with both "." and ","
 * the last one is the decimal mark, and the same mark more than once
 * separates thousands (groups of three after one to three digits;
 * 192.168.1.10 is no number). A lone mark is the decimal, unless it is
 * $thousands and stands before three digits: with '.', as Turkish writes,
 * 1.250 is 1250 and 1,25 is 1.25; with ',', as English does, 1,250 is 1250
 * and 1.25 is 1.25. Pure.
 *
 * @param mixed  $text
 * @param string $thousands the mark that groups thousands when it stands
 *                          alone: '.', ',' or '' for neither
 * @return string|null
 */
function pg_import_cell_number($text, $thousands)
{
    // "1.234, 2" is a list of numbers as a table's download writes one.
    if (preg_match('/[.,]\s+[-+]?[0-9]/u', (string) $text)) {
        return null;
    }

    $text = str_replace(array(' ', "\u{00A0}", "\u{2009}", "\u{202F}", "'", "\u{2019}"), '', trim((string) $text));

    if (!preg_match('/^[-+]?[0-9.,]+$/', $text) || !preg_match('/[0-9]/', $text)) {
        return null;
    }

    $dot = strrpos($text, '.');
    $comma = strrpos($text, ',');

    if (($dot !== false) && ($comma !== false)) {
        $mark = ($dot > $comma) ? '.' : ',';
        $text = str_replace(($mark === '.') ? ',' : '.', '', $text);
    } else {
        $mark = ($dot !== false) ? '.' : (($comma !== false) ? ',' : '');

        if (($mark !== '') && (substr_count($text, $mark) > 1)) {
            // Thousands only in groups of three after a head of one to
            // three digits: 192.168.1.10 and 1.2.3 are no number.
            if (!preg_match('/^[-+]?[1-9][0-9]{0,2}(?:' . preg_quote($mark, '/') . '[0-9]{3})+$/', $text)) {
                return null;
            }

            $text = str_replace($mark, '', $text);
            $mark = '';
        } elseif (($mark !== '') && ($mark === $thousands)
            && preg_match('/^[-+]?[1-9][0-9]{0,2}[.,][0-9]{3}$/', $text)) {
            $text = str_replace($mark, '', $text);
            $mark = '';
        }
    }

    $text = ltrim(($mark === ',') ? str_replace(',', '.', $text) : $text, '+');

    return preg_match('/^-?(?:[0-9]+(?:\.[0-9]+)?|\.[0-9]+)$/', $text) ? $text : null;
}

/**
 * A negative number or amount of a file with its minus in front, as
 * pg_import_cell_number() reads one: (200,00), 200,00-, 200,00 - and the
 * typographic minus (U+2212), with a currency inside or beside, are how
 * statements and accounting programs write it. A second sign, "(-5)", and
 * brackets about anything but one figure, "(212) 555 11 22", are left as
 * they are, and so is 50.- or 50,-, a price without cents. Only for a file's
 * cells: a number typed on a screen is read as the browser reads it, which
 * knows none of these. Pure.
 *
 * @param mixed $text
 * @return string
 */
function pg_import_cell_minus($text)
{
    $text = trim(str_replace("\u{2212}", '-', (string) $text));
    $currency = '(?:[A-Z]{3}|TL|\x{20BA}|\$|\x{20AC}|\x{00A3})';
    $figure = "([.,]?[0-9](?:[0-9.,\\s'\x{2019}]*[0-9])?)";

    if (!preg_match('/^(' . $currency . '?)\s*\(\s*(' . $currency . '?)\s*' . $figure . '\s*(' . $currency . '?)\s*\)\s*(' . $currency . '?)$/u', $text, $parts)
        && !preg_match('/^(' . $currency . '?)\s*()' . $figure . '\s*(?:-\s*()(' . $currency . '?)|(' . $currency . ')\s*-)$/u', $text, $parts)) {
        return $text;
    }

    $figure = $parts[3];
    unset($parts[0], $parts[3]);
    $named = array_values(array_filter($parts, 'strlen'));

    if (count($named) > 1) {
        return $text;
    }

    // Nothing is not below zero: 0,00- is 0,00.
    return (preg_match('/[1-9]/', $figure) ? '-' : '') . $figure . ($named ? ' ' . $named[0] : '');
}

/**
 * The text a cell writes over a stored one: the stored text itself when the
 * two differ in their line ends alone, since a spreadsheet or a text editor
 * turns CRLF into LF, or back, when it saves a file. Pure.
 *
 * @param mixed $cell
 * @param mixed $stored
 * @return string
 */
function pg_import_line_ends_kept($cell, $stored)
{
    $plain = function ($text) {
        return str_replace(array("\r\n", "\r"), "\n", $text);
    };
    $cell = (string) $cell;
    $stored = (string) $stored;

    return ($plain($cell) === $plain($stored)) ? $stored : $cell;
}
