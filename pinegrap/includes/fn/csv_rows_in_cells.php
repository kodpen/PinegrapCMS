<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A comma separated file that a spreadsheet opened with another list
 * separator (Excel in Turkish, German, French ... splits on a semicolon) and
 * saved again. Every row stood in the first cell, so every row comes back as
 * one quoted cell with its quotes doubled:
 *
 *   "name","price"      is shown as   name,"price"
 *   "PEN","12.50"                     PEN,"12.50"
 *
 *   and saved as   "name,""price"""
 *                  "PEN,""12.50"""
 *
 * Opening takes the quotes off the row's first cell and leaves the rest as it
 * was. A semicolon in the row's text splits it into more cells, and a line
 * break in its text ends the row: the next line stands in a row of its own.
 * A quote right after either is taken for the new cell's and lost.
 *
 * pg_csv_open() hands such a file on as the comma separated file it was. What
 * the spreadsheet may have changed on the way cannot be put back by guessing,
 * so one doubtful row refuses the file with its line.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// How many lines are looked at for a row in one cell when the headings are not.
define('PG_CSV_ROWS_IN_CELLS_LOOK', 50);

/**
 * The file with its rows taken out of their cells, one line a saved line, so
 * a row keeps its line number.
 *
 * @param resource $handle UTF-8 lines, at the headings
 * @param int      $line   set to the first line that cannot be taken apart,
 *                         0 when there is none
 * @return resource|false the handle where it was when the file is not such a
 *                        one, the copy at its start, or false, the handle
 *                        closed: $line says where, or the copy did not fit
 */
function pg_csv_rows_in_cells_handle($handle, &$line = 0)
{
    $line = 0;
    $start = (int) ftell($handle);
    $found = pg_csv_rows_in_cells_found($handle);
    fseek($handle, $start);

    if (!$found) {
        return $handle;
    }

    $separator = $found['separator'];
    // A workbook turned into a CSV file with commas is written for the
    // backslash reader (pg_sheet_import_csv_line()).
    $escape = ($separator === ',') ? '\\' : "\0";
    $copy = fopen('php://temp', 'w+');
    $written = true;
    $width = 0;
    $record = null;
    $began = 1;
    $next = 1;
    $cut = false;
    $state = null;

    while ($written && is_array($cells = fgetcsv($handle, 0, $separator, '"', $escape))) {
        $at = $next;
        $next += pg_csv_row_lines($cells);
        $count = count($cells);

        while ($cells && ((string) end($cells) === '')) {
            array_pop($cells);
        }

        // An empty line, inside a text or between two rows.
        if (!$cells) {
            if ($record === null) {
                $written = pg_stream_write_all($copy, "\n");
            } else {
                $record .= "\n";
            }

            continue;
        }

        $first = (string) array_shift($cells);
        $whole = ($next - $at) === 1;

        if ($record === null) {
            $began = $at;
            $record = pg_csv_rows_in_cells_first($first);
            $state = pg_csv_rows_in_cells_state($record);
        } elseif ($cut) {
            // Empty cells after the line before are the sheet's width, or the
            // semicolon that line ended with.
            $whole = false;
        } else {
            $state = pg_csv_rows_in_cells_joined($record, "\n", $first, $state);
        }

        // Each further cell was split off at a semicolon.
        foreach ($cells as $cell) {
            $state = ($whole && $state) ? pg_csv_rows_in_cells_joined($record, ';', (string) $cell, $state) : null;
        }

        if (!$whole || !$state) {
            break;
        }

        $cut = $count > (count($cells) + 1);

        if ($state['open']) {
            continue;
        }

        $count = pg_csv_rows_in_cells_count($record);
        $width = ($width === 0) ? $count : $width;

        if (($count === 0) || ($count !== $width)) {
            break;
        }

        $written = pg_stream_write_all($copy, $record . "\n");
        $record = null;
    }

    if ($written && ($record !== null)) {
        fclose($handle);
        fclose($copy);
        $line = $began;

        return false;
    }

    return pg_csv_copy_finish($handle, $copy, $written);
}

/**
 * Where a row stands at its end: 'open' when a quoted text goes on, 'text'
 * what it holds so far, its quotes doubled. Null when a quote stands where
 * none can. Pure.
 *
 * @param string $row the row from its start, or from a comma between two cells
 * @return array|null
 */
function pg_csv_rows_in_cells_state($row)
{
    if (preg_match('/^,?(?:(?:"(?:[^"]++|"")*+"|[^",]*+)(?:,|$))*+(?:"((?:[^"]++|"")*+))?$/D', $row, $parts) !== 1) {
        return null;
    }

    return array('open' => isset($parts[1]), 'text' => $parts[1] ?? '');
}

/**
 * The attribute a text ends in, from its equals sign on: style="color:red
 * gives ="color:red. '' when it ends in none, null when the text has a quote
 * that is no attribute's, beside which a lost one could not be told. Pure.
 *
 * @param string $text its quotes doubled
 * @return string|null
 */
function pg_csv_rows_in_cells_attribute($text)
{
    $rest = preg_replace('/=\s*+""[^"]*+""/', '', $text);

    if (!is_string($rest) || (preg_match('/^[^"]*+$/D', $rest) === 1)) {
        return is_string($rest) ? '' : null;
    }

    return (preg_match('/^[^"]*(=\s*+""[^"]*+)$/D', $rest, $parts) === 1) ? $parts[1] : null;
}

/**
 * Adds to a row the next piece of its text, which stood at the start of a
 * cell of its own: after a line break or a semicolon. A quote the piece began
 * with is gone, as the sheet took it for the cell's. Pure.
 *
 * In style="color:red;"> that is the quote that ends the attribute: inside
 * one, a piece that begins with > or with another attribute lost it, and it is
 * put back. A text whose quotes do not all belong to attributes is not put
 * right by guessing, nor is a piece the sheet may have read as a number, a
 * date or a formula.
 *
 * @param string $record the row so far, the piece is added
 * @param string $join
 * @param string $piece
 * @param array  $state  pg_csv_rows_in_cells_state() before the piece
 * @return array|null the state after it, null when it is in doubt
 */
function pg_csv_rows_in_cells_joined(&$record, $join, $piece, array $state)
{
    $attribute = pg_csv_rows_in_cells_attribute($state['text']);

    // The sheet splits only a quoted text: anything else was typed beside it.
    if (!$state['open'] || ($attribute === null) || pg_csv_rows_in_cells_changed($piece)) {
        return null;
    }

    if (($attribute !== '') && preg_match('/^\s*(?:\/?>|[a-z][\w:-]*="")/i', $piece)) {
        $piece = '""' . $piece;
    }

    // The part that is still inside the text.
    preg_match('/^(?:[^"]++|"")*+/', $piece, $parts);
    $attribute = pg_csv_rows_in_cells_attribute($attribute . $join . $parts[0]);
    $record .= $join . $piece;

    if ($attribute === null) {
        return null;
    }

    if ($parts[0] === $piece) {
        return array('open' => true, 'text' => $attribute);
    }

    // The text ends here: an attribute that did not has lost its quote.
    return ($attribute === '') ? pg_csv_rows_in_cells_state((string) substr($piece, strlen($parts[0]) + 1)) : null;
}

/**
 * Whether the rows of a file stand in one cell each, told from its headings,
 * or from a row below headings that were never quoted (their line comes back
 * as it was, or quoted for its commas).
 *
 * @param resource $handle at the headings, moved
 * @return array|null 'separator' of the cells as they were saved
 */
function pg_csv_rows_in_cells_found($handle)
{
    $header = rtrim((string) fgets($handle), "\r\n");
    $quoted = ($header !== '') && ($header[0] === '"');
    $cell = $quoted ? pg_csv_rows_in_cells_whole($header) : null;
    $width = 0;

    // name","price: LibreOffice takes the first and the last quote of the row
    // off, and those inside its texts, so it is known here and refused later.
    if (($cell === null) || ((strpos($cell['text'], '","') === false) && (pg_csv_rows_in_cells_quoted($cell['text']) < 2))) {
        $plain = ($cell !== null) ? $cell['text'] : rtrim($header, ";\t");

        if (strpbrk($plain, "\";\t") !== false) {
            return null;
        }

        $width = substr_count($plain, ',') + 1;

        if ($width < 2) {
            return null;
        }
    }

    // The separator is what follows a cell; a sheet of one column has none.
    $separator = $cell['after'] ?? '';
    $looked = 0;

    while ((($width === 0) ? ($separator === '') : ($looked < PG_CSV_ROWS_IN_CELLS_LOOK)) && (($line = fgets($handle)) !== false)) {
        $looked++;

        if ($width === 0) {
            $separator = preg_match('/^"(?:[^"]|"")*"([;,\t])/', $line, $parts) ? $parts[1] : '';
            continue;
        }

        $row = pg_csv_rows_in_cells_whole(rtrim($line, "\r\n"));

        if (($row !== null) && ($row['after'] !== ',') && (pg_csv_rows_in_cells_quoted($row['text']) === $width)) {
            return array('separator' => ($row['after'] !== '') ? $row['after'] : ';');
        }
    }

    return ($width === 0) ? array('separator' => ($separator !== '') ? $separator : ';') : null;
}

/**
 * A saved line that is one quoted cell, with the empty cells after it. Pure.
 *
 * @param string $line
 * @return array|null 'text' of the cell, 'after' the separator, '' for none
 */
function pg_csv_rows_in_cells_whole($line)
{
    if (!preg_match('/^"((?:[^"]|"")+)"(;*|,*|\t*)$/D', $line, $parts)) {
        return null;
    }

    return array('text' => str_replace('""', '"', $parts[1]), 'after' => (string) substr($parts[2], 0, 1));
}

/**
 * The number of cells of a row that stood in one cell and has a quoted cell
 * in it; 0 for a text that is no such row. Pure.
 *
 * @param string $text
 * @return int
 */
function pg_csv_rows_in_cells_quoted($text)
{
    if ((strpos($text, ',"') === false) && (strpos($text, '",') === false)) {
        return 0;
    }

    return pg_csv_rows_in_cells_count(pg_csv_rows_in_cells_first($text));
}

/**
 * The start of a row with the quotes of its first cell put back. Pure.
 *
 * @param string $text
 * @return string
 */
function pg_csv_rows_in_cells_first($text)
{
    $text = (string) $text;

    if (($text === '') || ($text[0] === '"')) {
        return $text;
    }

    $end = strpos($text, ',');
    $end = ($end === false) ? strlen($text) : $end;

    return '"' . str_replace('"', '""', substr($text, 0, $end)) . '"' . substr($text, $end);
}

/**
 * The number of cells of a comma separated row, 0 when a quote stands where
 * none can: the row is not whole. Pure.
 *
 * @param string $record
 * @return int
 */
function pg_csv_rows_in_cells_count($record)
{
    $length = strlen($record);
    $at = 0;
    $count = 0;

    while (true) {
        // Possessive: a long description must not meet the backtrack limit.
        if (preg_match('/\G(?:"(?:[^"]++|"")*+"|[^",\r\n]*+)(?=,|$)/D', $record, $parts, 0, $at) !== 1) {
            return 0;
        }

        $count++;
        $at += strlen($parts[0]);

        if ($at >= $length) {
            return $count;
        }

        $at++;
    }
}

/**
 * Whether a piece of a text, which stood at the start of a cell of its own,
 * may read otherwise than it was written: a number, a date or a yes and no the
 * sheet wrote its own way, or a formula's error. Pure.
 *
 * @param string $piece
 * @return bool
 */
function pg_csv_rows_in_cells_changed($piece)
{
    $piece = trim((string) $piece);

    return (preg_match('/^[+-]?[\d.,:\/ -]*\d[\d.,:\/ -]*%?(?:E[+-]?\d+)?$/iD', $piece) === 1)
        || (preg_match('/^#[\p{Lu}\d\/]+[!?]?$/uD', $piece) === 1)
        || in_array(mb_strtolower($piece, 'UTF-8'), array('true', 'false', 'doğru', 'yanlış', 'wahr', 'falsch', 'vrai', 'faux', 'verdadero', 'falso'), true)
        || pg_sheet_date_cell($piece);
}
