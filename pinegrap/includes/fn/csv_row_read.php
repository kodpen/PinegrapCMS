<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The next row of a CSV file an import reads, whichever of the two ways a
 * quote after a backslash is written in: a panel export and a spreadsheet
 * mean nothing by the backslash, the CSV file a workbook was turned into is
 * written for fgetcsv()'s backslash escape (pg_sheet_import_csv_line()).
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
 * The next row of an import's file, false at its end. No length cap: with
 * fgetcsv()'s 100,000, an unquoted cell longer than that was cut, and the
 * rest of its line came in as a record of its own.
 *
 * A quote after a backslash is written in two ways: a spreadsheet and an
 * export double it and mean nothing by the backslash, so "C:\" is a
 * whole cell; pg_sheet_import_csv_line() (a converted
 * workbook, a restore file) writes it for fgetcsv()'s backslash escape and quotes
 * every cell. A row that holds one is read as the second when it is whole
 * so, with a cell for each heading, and else as the first.
 *
 * @param resource $handle    pg_csv_open()
 * @param string   $separator pg_csv_read_separator()
 * @param int      $width     how many headings the file has, 0 for the
 *                            heading row itself
 * @return array|false
 */
function pg_csv_row_read($handle, $separator, $width = 0)
{
    $start = ftell($handle);
    $row = fgetcsv($handle, 0, $separator, '"', '\\');
    $end = ftell($handle);

    // PHP before 7.4 answers false, not a row, for a quote open to the file's
    // end, which a cell closing on a backslash is to the backslash escape: the
    // text is looked at all the same.
    if (($start === false) || ($end === false) || ($end <= $start)) {
        return $row;
    }

    fseek($handle, $start);
    $text = (string) fread($handle, $end - $start);

    // A memory or disk stream may give less than asked in one read.
    while ((strlen($text) < $end - $start) && (($more = (string) fread($handle, $end - $start - strlen($text))) !== '')) {
        $text .= $more;
    }

    $next = fgetc($handle);

    // The two ways differ only where a quote follows a backslash. Where every
    // cell is quoted, so is the first one of the next row.
    $escaped = (strpos($text, '\\"') === false)
        || (is_array($row) && (($width === 0) || (count($row) === $width)) && in_array($next, array('"', "\r", "\n", false), true) && pg_csv_row_read_whole($text, $separator, true));

    if (!$escaped) {
        $plain = pg_csv_row_read_plain($handle, $start);

        if (($plain !== '') && pg_csv_row_read_whole($plain, $separator, false)) {
            fseek($handle, $start);

            // No character of a file's text is NUL: plain CSV on every PHP,
            // as '' is taken from 7.4 on only.
            return fgetcsv($handle, 0, $separator, '"', "\0");
        }
    }

    fseek($handle, $end);

    return $row;
}

/**
 * The text of the row at $start when a backslash means nothing: the lines
 * up to the one that closes every quote. '' for a row that does not end
 * within 8 MB or closes no quote.
 *
 * @param resource $handle
 * @param int      $start
 * @return string
 */
function pg_csv_row_read_plain($handle, $start)
{
    fseek($handle, $start);
    $text = '';
    $quotes = 0;

    while ((strlen($text) < 8388608) && (($line = fgets($handle)) !== false)) {
        $text .= $line;
        $quotes += substr_count($line, '"');

        if ($quotes % 2 === 0) {
            return $text;
        }
    }

    return '';
}

/**
 * Whether a row's text is well formed to its last character. Plain CSV: each
 * cell quoted whole, its quotes doubled, or without a quote at all. With the
 * backslash escape: every cell quoted as pg_sheet_import_csv_line() writes
 * it. Pure.
 *
 * @param string $text
 * @param string $separator
 * @param bool   $escape
 * @return bool
 */
function pg_csv_row_read_whole($text, $separator, $escape)
{
    $mark = preg_quote($separator, '/');
    $cell = $escape
        ? '"(?:[^"\\\\]++|\\\\.|"")*+"\\\\?'
        : '(?:"(?:[^"]++|"")*+"|[^"' . $mark . '\r\n]*+)';

    return preg_match('/\A' . $cell . '(?:' . $mark . $cell . ')*+\r?\n?\z/s', $text) === 1;
}
