<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - bank statements.
 *
 * The statement a bank lets its customers download, taken in line by line
 * and matched against the books: a line the till already has (the same
 * amount, the same way, within a few days) is matched to that movement; the
 * rest are recorded from the statement screen - as a collection or a payment
 * on an account, closing an invoice when one is named, or as an expense paid
 * from the bank - or set aside. Nothing is written to the books until the
 * operator says so.
 *
 * Banks export in their own layout, so the columns are chosen once per bank
 * account and remembered (erp_bank_statements.mapping). A line is known by a
 * hash of its day, amount and words, and of how many times the same day,
 * amount and words came before it in the file, so a statement taken in twice,
 * or two that overlap, add each line once, while two real lines that read
 * alike (two transfer fees on one day) are both kept.
 *
 * The file is a CSV or the Excel workbook internet banking offers beside it
 * (.xlsx, or the older .xls), or an OpenDocument sheet (.ods) for a statement
 * saved again from LibreOffice; a workbook's sheet (the one the sheet question
 * chose when it has more than one) becomes the same rows of cells a CSV does,
 * so the columns, the hash and the matching never learn which one arrived.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

if (!defined('ERP_BANK_IMPORT_MAX_ROWS')) {
    define('ERP_BANK_IMPORT_MAX_ROWS', 3000);
}

/**
 * Whether the 4.102 tables are there.
 *
 * @return bool
 */
function erp_bank_import_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('waf_table_has_column') && waf_table_has_column('erp_bank_statements', 'mapping')
            && waf_table_has_column('erp_bank_statement_lines', 'line_hash');
    }

    return $ready;
}

/**
 * @return array  status => [label, badge colour]
 */
function erp_bank_line_statuses()
{
    return array(
        'new' => array(lang('To do'), 'warning'),
        'matched' => array(lang('Matched'), 'success'),
        'recorded' => array(lang('Recorded'), 'primary'),
        'ignored' => array(lang('Put aside'), 'secondary'),
    );
}

/**
 * Read an uploaded CSV into rows of cells: the separator is the one given, or
 * guessed from the first lines (see erp_bank_csv_separator()), and the
 * character set is found by erp_bank_csv_lines().
 * The non-empty lines come back too, so the statement can keep them and be
 * split again on another separator before its columns are chosen.
 *
 * @param string $path
 * @param string $separator  One character, or '' to guess it
 * @param string $encoding   The character set a person picked, '' for none
 * @param array|null $set    Set to what the file was read as (pg_csv_read_state())
 * @return array ['rows' => array, 'lines' => array, 'error' => string]
 */
function erp_bank_read_csv($path, $separator = '', $encoding = '', &$set = null)
{
    $read = erp_bank_csv_lines($path, $encoding, $set);

    if ($read['error'] !== '') {
        return array('rows' => array(), 'lines' => array(), 'error' => $read['error']);
    }

    return array('rows' => erp_bank_csv_split($read['lines'], $separator), 'lines' => $read['lines'], 'error' => '');
}

/**
 * The non-empty lines of an uploaded CSV as UTF-8 text, the byte order mark
 * dropped; a file of more than ERP_BANK_IMPORT_MAX_ROWS is refused. Read by
 * pg_csv_bytes_utf8(): with no pick, a file that is not UTF-8 is read the way
 * the banks of the site's country save it.
 *
 * @param string $path
 * @param string $encoding The character set a person picked, '' for none
 * @param array|null $set  Set to what the file was read as (pg_csv_read_state())
 * @return array ['lines' => array, 'error' => string]
 */
function erp_bank_csv_lines($path, $encoding = '', &$set = null)
{
    $text = @file_get_contents($path);

    if (($text === false) || ($text === '')) {
        return array('lines' => array(), 'error' => lang('The file could not be read.'));
    }

    $text = pg_csv_bytes_utf8($text, $encoding, $set);

    if ($text === null) {
        return array('lines' => array(), 'error' => pg_csv_open_message($set['error'], $set));
    }

    $lines = array();
    foreach (erp_bank_csv_joined(preg_split('/\r\n|\r|\n/', $text)) as $line) {
        if (count($lines) >= ERP_BANK_IMPORT_MAX_ROWS) {
            return array('lines' => array(), 'error' => erp_bank_too_long());
        }

        $lines[] = $line;
    }

    if (empty($lines)) {
        return array('lines' => array(), 'error' => lang('The file has no lines.'));
    }

    return array('lines' => $lines, 'error' => '');
}

/**
 * What a file with more rows than a statement takes is refused with: taken
 * in up to the limit, its last movements would be missing without a word.
 *
 * @return string
 */
function erp_bank_too_long()
{
    return lang(array(
        'string' => 'The file has more than {var:1} rows. Download the statement for a shorter period and take the parts in one after the other.',
        'vars' => array(number_format(ERP_BANK_IMPORT_MAX_ROWS, 0, '', '')),
    ));
}

/**
 * Split a CSV's lines into rows of trimmed cells, quotes respected.
 *
 * @param array  $lines
 * @param string $separator  One character, or '' for erp_bank_csv_separator()'s guess
 * @return array
 */
function erp_bank_csv_split($lines, $separator = '')
{
    $lines = array_values(array_filter(array_map('strval', (array) $lines), function ($line) {
        return trim($line) !== '';
    }));

    if (!is_string($separator) || (strlen($separator) !== 1)) {
        $separator = erp_bank_csv_separator($lines);
    }

    $rows = array();
    foreach ($lines as $line) {
        $rows[] = array_map('erp_bank_plain_cell', erp_bank_csv_cells($line, $separator));
    }

    return $rows;
}

/**
 * A cell without the blanks around it; one that is a date or an amount and
 * nothing more also with the digits 0-9, whatever script it is written in
 * (٢٣/٠٩/٢٠٢٦, ۱٬۲۵۰٫۵۰, ２０２６), and without the marks that turn the
 * reading direction. Any other text keeps the characters the bank wrote.
 *
 * @param string $text
 * @return string
 */
function erp_bank_plain_cell($text)
{
    $text = trim((string) $text);

    // Arabic and Persian digits, full-width characters, direction marks.
    if ((strlen($text) > 120) || (preg_match('/\xD9[\xA0-\xAC]|\xDB[\xB0-\xB9]|\xEF\xBC|\xE2\x80[\x8E\x8F\xAA-\xAE]|\xE2\x81[\xA6-\xA9]|\xD8\x9C/', $text) !== 1)) {
        return $text;
    }

    require_once(__DIR__ . '/bank_guess.php');

    $plain = strtr(pg_full_width_plain($text), array(
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        '٫' => '.', '٬' => ',',
    ));
    $plain = trim((string) preg_replace('/[\x{061C}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $plain));

    // 家賃９月 is a text, though as short as a currency's name; ５００円 is not.
    $worded = (preg_match('/(?![円圓元원])[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}]/u', $plain) === 1);

    return (erp_bank_cell_is_date($plain) || (!$worded && erp_bank_cell_is_money($plain))) ? $plain : $text;
}

/**
 * The cells of one CSV line. A quote inside a quoted cell is written twice; a
 * backslash is a character like any other, so a text that ends in one does
 * not run into the amount behind it (str_getcsv() can be told so from PHP 7.4
 * on). A quote that opens a cell and is not closed before the next separator
 * holds nothing together: it stands for itself, and the line keeps its cells.
 * Pure.
 *
 * @param string $line
 * @param string $separator  one character
 * @return string[]
 */
function erp_bank_csv_cells($line, $separator)
{
    $line = (string) $line;

    if (strpos($line, '"') === false) {
        return explode($separator, $line);
    }

    $cells = array();
    $at = 0;

    do {
        $quoted = erp_bank_csv_quoted($line, $at, $separator);
        $from = $quoted ? $quoted['end'] : $at;
        $next = strpos($line, $separator, $from);
        $rest = ($next === false) ? (string) substr($line, $from) : (string) substr($line, $from, $next - $from);
        $cells[] = $quoted ? $quoted['text'] . $rest : $rest;
        $at = ($next === false) ? -1 : $next + 1;
    } while ($at >= 0);

    return $cells;
}

/**
 * The quoted text a cell starts with.
 *
 * @param string $line
 * @param int    $at         where the cell starts
 * @param string $separator  one character
 * @return array|null  ['text' => string, 'end' => the place behind its closing
 *                     quote]; 'end' is -1 where the line ends inside it; null
 *                     for a cell that is not quoted, or whose quote is a stray one
 */
function erp_bank_csv_quoted_open($line, $at, $separator)
{
    $start = $at + strspn($line, ($separator === "\t") ? ' ' : " \t", $at);

    if (($line[$start] ?? '') !== '"') {
        return null;
    }

    $text = '';
    $from = $start + 1;

    while (($quote = strpos($line, '"', $from)) !== false) {
        $text .= substr($line, $from, $quote - $from);
        $after = $line[$quote + 1] ?? '';

        if ($after === '"') {
            $text .= '"';
            $from = $quote + 2;
            continue;
        }

        $behind = ltrim((string) substr($line, $quote + 1), ($separator === "\t") ? ' ' : " \t");

        if (($behind === '') || ($behind[0] === $separator)) {
            return array('text' => $text, 'end' => $quote + 1);
        }

        // Some programs write a quote inside a cell as \".
        if (substr($text, -1) === '\\') {
            $text .= '"';
            $from = $quote + 1;
            continue;
        }

        return (strpos($text, $separator) === false) ? array('text' => $text, 'end' => $quote + 1) : null;
    }

    return array('text' => $text . substr($line, $from), 'end' => -1);
}

/**
 * erp_bank_csv_quoted_open() of a line that stands alone: a quote it does not
 * close is a stray one.
 *
 * @param string $line
 * @param int    $at
 * @param string $separator
 * @return array|null
 */
function erp_bank_csv_quoted($line, $at, $separator)
{
    $quoted = erp_bank_csv_quoted_open($line, $at, $separator);

    return ($quoted && ($quoted['end'] >= 0)) ? $quoted : null;
}

/**
 * The lines of a CSV without the empty ones, a line that ends inside a quoted
 * cell joined by a space to the ones the cell goes on in: a bank writes a long
 * description over several lines. It is joined only where the quote is closed
 * within twenty lines and no line between starts with a date in a cell of its
 * own; otherwise the quote is a stray one and every line stays by itself.
 *
 * @param string[] $lines
 * @return string[]
 */
function erp_bank_csv_joined($lines)
{
    $lines = array_values(array_filter((array) $lines, function ($line) {
        return trim((string) $line) !== '';
    }));

    if (strpos(implode('', $lines), '"') === false) {
        return $lines;
    }

    $separator = erp_bank_csv_separator($lines);
    $joined = array();

    for ($at = 0; $at < count($lines); $at++) {
        $line = $lines[$at];

        for ($more = 1; ($more <= 20) && isset($lines[$at + $more]) && erp_bank_csv_ends_quoted($line, $separator); $more++) {
            $next = $lines[$at + $more];

            $first = erp_bank_plain_cell(erp_bank_csv_cells($next, $separator)[0]);

            // 02.10.2026" is the end of the text, 02.10.2026 the next movement.
            if ((strpos($next, $separator) !== false) && (substr($first, -1) !== '"') && (erp_bank_date($first) !== '')) {
                break;
            }

            $line .= ' ' . $next;
        }

        if (($line !== $lines[$at]) && !erp_bank_csv_ends_quoted($line, $separator)) {
            $joined[] = $line;
            $at += $more - 1;
        } else {
            $joined[] = $lines[$at];
        }
    }

    return $joined;
}

/**
 * Whether a CSV line ends inside a quoted cell.
 *
 * @param string $line
 * @param string $separator
 * @return bool
 */
function erp_bank_csv_ends_quoted($line, $separator)
{
    $at = (strpos($line, '"') === false) ? -1 : 0;

    while ($at >= 0) {
        $quoted = erp_bank_csv_quoted_open($line, $at, $separator);

        if ($quoted && ($quoted['end'] < 0)) {
            return true;
        }

        $next = strpos($line, $separator, $quoted ? $quoted['end'] : $at);
        $at = ($next === false) ? -1 : $next + 1;
    }

    return false;
}

/**
 * The separators the column screen offers, by the name the form posts: a
 * tab sent as the character itself could be trimmed on the way.
 *
 * @return array  name => character ('' for the guess)
 */
function erp_bank_csv_separators()
{
    return array('auto' => '', 'semicolon' => ';', 'comma' => ',', 'tab' => "\t", 'pipe' => '|');
}

/**
 * A posted separator name, or 'auto' for anything the screen does not offer.
 *
 * @param mixed $key
 * @return string
 */
function erp_bank_csv_separator_key($key)
{
    return (is_string($key) && array_key_exists($key, erp_bank_csv_separators())) ? $key : 'auto';
}

/**
 * The character of a separator name; '' (guess it) for 'auto' and unknown names.
 *
 * @param mixed $key
 * @return string
 */
function erp_bank_csv_separator_char($key)
{
    $separators = erp_bank_csv_separators();

    return $separators[erp_bank_csv_separator_key($key)];
}

/**
 * The separator of a CSV statement: the candidate that reads the most of the
 * first lines as transactions (erp_bank_cells_are_movement(), a date and a
 * non-zero amount in cells of their own).
 *
 * Counting the character itself picks the wrong one in a Turkish bank's
 * export: the commas in the descriptions and the decimal commas of the
 * amounts outnumber the semicolons, and the file came apart on the commas.
 * Counting columns alone is not enough either: a title block of lines with
 * one comma each, or a tab file with no heading row, splits as evenly on the
 * decimal comma. Movements decide; when they tie, the candidate whose most
 * common column width (above one) covers more lines wins, and the earlier
 * candidate after that. Lines are split as CSV (quotes respected), so a
 * quoted cell does not count its separators. A file where no candidate
 * finds anything is read with the semicolon.
 *
 * @param array $lines  The file's lines
 * @return string
 */
function erp_bank_csv_separator($lines)
{
    $sample = array();

    foreach ((array) $lines as $line) {
        if (trim((string) $line) !== '') {
            $sample[] = (string) $line;
        }

        if (count($sample) >= 50) {
            break;
        }
    }

    $separator = ';';
    $bestMovements = 0;
    $best = 0;

    foreach (array(';', ',', "\t", '|') as $candidate) {
        $widths = array();
        $movements = 0;

        foreach ($sample as $line) {
            $cells = array_map('erp_bank_plain_cell', erp_bank_csv_cells($line, $candidate));
            $width = count($cells);

            if ($width > 1) {
                $widths[$width] = ($widths[$width] ?? 0) + 1;

                if (erp_bank_cells_are_movement($cells)) {
                    $movements++;
                }
            }
        }

        $score = empty($widths) ? 0 : max($widths);

        if (($movements > $bestMovements) || (($movements === $bestMovements) && ($score > $best))) {
            $bestMovements = $movements;
            $best = $score;
            $separator = $candidate;
        }
    }

    return $separator;
}

/**
 * Read an uploaded statement into rows of cells, by the name the operator's
 * machine gave it: a workbook is read from the sheet asked for (the first
 * unless the sheet question chose another), anything else as CSV. The bank's title block above the transactions is dropped (see
 * erp_bank_rows_from_heading()), so the column screen opens on the heading.
 * A document that is neither (Numbers, PDF) is refused rather than read as
 * text.
 *
 * A CSV also returns its lines ('csv_lines'), which the statement keeps so
 * the column screen can split them again on another separator.
 *
 * @param string $path
 * @param string $file_name
 * @param int    $sheet  which sheet of a workbook, 0 for the first
 * @param string $encoding the character set picked for a CSV, '' for none
 * @param array|null $set  set to what a CSV was read as (pg_csv_read_state()), null for a workbook
 * @return array ['rows' => array, 'error' => string, 'csv_lines' => array (CSV only)]
 */
function erp_bank_read_file($path, $file_name, $sheet = 0, $encoding = '', &$set = null)
{
    $set = null;
    $extension = strtolower((string) pathinfo((string) $file_name, PATHINFO_EXTENSION));

    if (in_array($extension, array('numbers', 'pdf'), true)) {
        return array('rows' => array(), 'error' => lang('Save the statement as Excel (.xlsx or .xls), OpenDocument (.ods) or CSV and take it in again.'));
    }

    if (in_array($extension, array('xlsx', 'xlsm', 'xls', 'ods'), true)) {
        $read = erp_bank_read_spreadsheet($path, $extension, $sheet);
    } else {
        $read = erp_bank_read_csv($path, '', $encoding, $set);
        $read['csv_lines'] = $read['lines'];
        unset($read['lines']);
    }

    if ($read['error'] === '') {
        require_once(__DIR__ . '/bank_guess.php');
        $read['named'] = erp_bank_title_currencies($read['rows']);
        $read['rows'] = erp_bank_rows_from_heading($read['rows']);
    }

    return $read;
}

/**
 * Read one sheet of a workbook into rows of cells.
 *
 * Every format (.xlsx, .xls, .ods) is read a row at a time by the sheet
 * reader (pg_sheet_rows(), includes/fn/sheet_read.php): no library holds the
 * workbook. A number that is a date by its cell format comes out as Y-m-d,
 * any other number in the machine form erp_bank_amount() reads without
 * guessing (two decimals, a point). An .xls or .ods row is squared to the
 * widest row, as those files were read before; an .xlsx row ends at its last
 * cell.
 *
 * @param string $path
 * @param string $extension  xlsx | xlsm | xls | ods
 * @param int    $sheet      which sheet, 0 for the first
 * @return array ['rows' => array, 'error' => string]
 */
function erp_bank_read_spreadsheet($path, $extension, $sheet = 0)
{
    $kind = pg_sheet_kind('statement.' . $extension);
    $rows = array();
    $width = 0;
    $error = '';

    foreach (pg_sheet_rows($path, $kind, $error, $sheet) as $row) {
        $cells = array();

        foreach ($row as $cell) {
            $cells[] = erp_bank_plain_cell(erp_bank_xls_cell($cell));
        }

        if (implode('', $cells) === '') {
            continue;
        }

        if (count($rows) >= ERP_BANK_IMPORT_MAX_ROWS) {
            return array('rows' => array(), 'error' => erp_bank_too_long());
        }

        $rows[] = $cells;
        $width = max($width, count($cells));
    }

    // What was read before the reader gave up is not taken.
    if ($error !== '') {
        return array('rows' => array(), 'error' => ($error === 'large') ? lang('The file is too large.') : lang('The file could not be read.'));
    }

    if (empty($rows)) {
        return array('rows' => array(), 'error' => lang('The file has no lines.'));
    }

    if ($kind !== 'xlsx') {
        foreach ($rows as $index => $cells) {
            $rows[$index] = array_pad($cells, $width, '');
        }
    }

    return array('rows' => $rows, 'error' => '');
}

/**
 * One cell of the sheet reader as the text a CSV would have carried: a date
 * by its format, a number in the machine form (erp_bank_sheet_value()), a
 * boolean as 1 or 0, text and an error such as #DIV/0! as they are.
 *
 * @param array|null $cell  a cell of pg_sheet_rows()
 * @return string
 */
function erp_bank_xls_cell($cell)
{
    if (!is_array($cell) || !isset($cell['v'])) {
        return '';
    }

    $value = (string) $cell['v'];

    switch (isset($cell['t']) ? (string) $cell['t'] : 's') {
        case 'd':
            return erp_bank_sheet_value($value, 'date');

        case 'n':
            // The currency its format shows, written beside it as in a CSV.
            if (isset($cell['currency'])) {
                require_once(__DIR__ . '/bank_guess.php');
                $currency = erp_bank_format_currency($cell['currency']);

                return erp_bank_sheet_value($value, 'n') . (($currency !== '') ? ' ' . $currency : '');
            }

            return erp_bank_sheet_value($value, 'n');

        case 'b':
            return erp_bank_sheet_value($value, 'b');

        default:
            return $value;
    }
}

/**
 * A number cell of a workbook as the text a CSV would have carried.
 *
 * A date is a day count since 30 December 1899 and comes out as Y-m-d (with
 * the time of day when it has one), counted in UTC so a server west of
 * Greenwich does not move it a day back. Any other number keeps its digits
 * when it is whole and is rounded to two decimals otherwise: the file holds
 * the binary float, and 1234.5599999999999 is a price of 1234.56.
 *
 * @param string $value  The cell's <v>
 * @param string $kind   n (number) | date | b (true/false)
 * @return string
 */
function erp_bank_sheet_value($value, $kind = 'n')
{
    $value = trim((string) $value);

    if ($kind === 'b') {
        return ($value === '1') ? '1' : '0';
    }

    if (($value === '') || !is_numeric($value)) {
        return $value;
    }

    if ($kind === 'date') {
        $stamp = (int) round(((float) $value - 25569) * 86400);

        return gmdate((((float) $value) == floor((float) $value)) ? 'Y-m-d' : 'Y-m-d H:i', $stamp);
    }

    if (preg_match('/^-?\d+$/', $value)) {
        return $value;
    }

    return number_format(round((float) $value, 2), 2, '.', '');
}

/**
 * Drop the bank's title block: the rows above the first transaction, except
 * the one just over it, which is where the column headings stand.
 *
 * A transaction row has a date in one cell and an amount in another: digits
 * with no more than a currency code around them, and not a date itself, so
 * a period written as two dates is not one (erp_bank_cells_are_movement(),
 * the same test the CSV separator is chosen by). Looked for in the first rows
 * only; a file where none is found is left as it is, and the lines that are
 * not dated amounts are skipped when the statement is built anyway.
 *
 * @param array $rows
 * @return array
 */
function erp_bank_rows_from_heading($rows)
{
    $rows = array_values((array) $rows);

    foreach (array_slice($rows, 0, 60) as $index => $cells) {
        if (erp_bank_cells_are_movement($cells)) {
            // An opening row of 0,00 stands between the heading and it.
            while (($index > 0) && erp_bank_cells_are_zero($rows[$index - 1])) {
                $index--;
            }

            return array_slice($rows, max(0, $index - 1));
        }
    }

    return $rows;
}

/**
 * Whether a row's cells read as a transaction: a date in one cell and a
 * non-zero amount in another, digits with no more than a currency code
 * around them and not a date itself.
 *
 * A date cell that holds a semicolon, a tab or a pipe is not taken as one:
 * it is a whole line split on the wrong separator (02.10.2026;KIRA;-800 out
 * of a semicolon file split on its decimal comma). The amount is compared
 * without an (int) cast, which on 32-bit PHP wraps a large float and can
 * make it zero.
 *
 * @param array $cells
 * @return bool
 */
function erp_bank_cells_are_movement($cells)
{
    $dated = false;
    $amount = false;
    $compact = 0;

    foreach ((array) $cells as $cell) {
        $cell = trim((string) $cell);

        // 20260923 is a date where the row has no other, else a number.
        if ((preg_match('/^\d{8}$/', $cell) === 1) && (erp_bank_date($cell) !== '')) {
            $compact++;
            continue;
        }

        if ((erp_bank_date($cell) !== '') || (erp_bank_date($cell, 'mdy') !== '')) {
            if (strpbrk($cell, ";\t|") === false) {
                $dated = true;
            }
        } elseif ((preg_match('/\d/', $cell) === 1) && ((preg_match_all('/\pL/u', $cell) <= 3) || erp_bank_cell_is_lettered($cell))) {
            $value = erp_bank_amount($cell);

            if (($value !== null) && ($value != 0)) {
                $amount = true;
            }
        }
    }

    return $dated ? ($amount || ($compact > 0)) : ($amount && ($compact > 0));
}

/**
 * Whether a row's cells hold a date and an amount of nothing: the opening
 * balance of a new account.
 *
 * @param array $cells
 * @return bool
 */
function erp_bank_cells_are_zero($cells)
{
    $dated = false;
    $zero = false;

    foreach ((array) $cells as $cell) {
        $dated = $dated || (erp_bank_date($cell) !== '') || (erp_bank_date($cell, 'mdy') !== '');
        $zero = $zero || (preg_match('/^\P{N}{0,5}0(?:[.,]0+)?\P{N}{0,5}$/u', trim((string) $cell)) === 1);
    }

    return $dated && $zero;
}

/**
 * Whether a cell of more letters than a currency's is an amount all the
 * same: 1.250,00 EUR CR, 800,00 TL Borç. Its decimals and words that are all
 * known tell it from a description with a number in it.
 *
 * @param string $cell
 * @return bool
 */
function erp_bank_cell_is_lettered($cell)
{
    if ((strlen($cell) > 60) || (preg_match('/^[^\d]*(?:[\d.,\'’\s]*\d)?[.,]\d{2}[^\d]*$/u', $cell) !== 1)) {
        return false;
    }

    require_once(__DIR__ . '/bank_letters.php');

    return erp_bank_letters_known($cell);
}

/**
 * A date as a bank writes it: 23.09.2026, 23/09/2026, 2026-09-23, with or
 * without a time after it, 20260923, or with a month's name (23 Sep 2026,
 * erp_bank_date_worded()). A day-first date is read month-first when the
 * bank writes them that way (US banks), and 26/09/23 year-first when it
 * writes those. A year of four digits in front is followed by the month,
 * unless the bank is said to write the day there. A year no bank can mean is
 * one of another calendar (erp_bank_year_fits()): no date.
 *
 * @param string $text
 * @param string $order  dmy | mdy | ymd (a two-digit year in front) | ydm (2026.23.09)
 * @return string  Y-m-d, or '' when it is not a date
 */
function erp_bank_date($text, $order = 'dmy')
{
    $text = trim((string) $text);

    if (preg_match('/^(\d{4})[-.\/](\d{1,2})[-.\/](\d{1,2})/', $text, $m)) {
        if ($order === 'ydm') {
            $m = array($m[0], $m[1], $m[3], $m[2]);
        }

        return (checkdate((int) $m[2], (int) $m[3], (int) $m[1]) && erp_bank_year_fits($m[1])) ? sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]) : '';
    }

    if (preg_match('/^(\d{1,2})[-.\/](\d{1,2})[-.\/](\d{4}|\d{2}(?!\d))/', $text, $m)) {
        if (($order === 'ymd') && (strlen($m[3]) === 2)) {
            $m = array($m[0], $m[3], $m[2], $m[1]);
        }

        $year = (strlen($m[3]) < 4) ? 2000 + (int) $m[3] : (int) $m[3];
        $day = ($order === 'mdy') ? (int) $m[2] : (int) $m[1];
        $month = ($order === 'mdy') ? (int) $m[1] : (int) $m[2];

        return (checkdate($month, $day, $year) && erp_bank_year_fits($year)) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : '';
    }

    // Eight digits, or a number and a name in either order.
    if (preg_match('/^(?:(?:19|20)\d{6}(?!\d)|\d{1,4}\D{0,12}\p{L}|\p{L}{2,}\D{0,3}\d)/u', $text) === 1) {
        require_once(__DIR__ . '/bank_dates.php');

        return erp_bank_date_worded($text);
    }

    return '';
}

/**
 * Whether a year of four digits can be a statement's. 1405 and 1446 are years
 * of the Iranian and the Islamic calendar, 2569 one of the Buddhist: stored as
 * they stand, the line would lie centuries away. They are not converted: the
 * months of the first two are not ours, and nothing in the file says which.
 *
 * @param int|string $year
 * @return bool
 */
function erp_bank_year_fits($year)
{
    return ((int) $year >= 1970) && ((int) $year <= 2100);
}

/**
 * The year of the first cell that is a date of another calendar, for a file
 * without a line that can be read: also a year of three digits in front, as
 * 115/09/23 in Taiwan.
 *
 * @param array $read  erp_bank_read_file()'s result
 * @return string  '' when there is none
 */
function erp_bank_other_calendar($read)
{
    foreach ((array) ($read['rows'] ?? array()) as $cells) {
        foreach ((array) $cells as $cell) {
            if ((preg_match('/^(\d{3,4})[-.\/](\d{1,2})[-.\/]\d{1,2}(?:\s|$)/', trim((string) $cell), $m) === 1)
                || (preg_match('/^\d{1,2}[-.\/](?:\d{1,2}[-.\/]|\D{0,3}\pL+\D{0,3})(\d{4})(?:\s|$)/u', trim((string) $cell), $m) === 1)) {
                if (!erp_bank_year_fits($m[1])) {
                    return $m[1];
                }
            }
        }
    }

    return '';
}

/**
 * An amount as a bank writes it: 1.234,56 or 1,234.56, a minus in front or a
 * trailing one (a dash, or a sign in parentheses, too), in parentheses, with a currency word or sign around it. The
 * minus may stand after the currency (TL -1.234,56, ₺-1.234,56) or end the
 * text behind it (1.234,56 TL-); a decimal separator with nothing in front
 * of it (.50) is still the decimals. A letter that says which way the money
 * went (800,00 D) is not read here: erp_bank_line_read() asks for its side.
 *
 * One separator with three digits behind it reads both ways: 1,234 is 1234
 * or 1.23. Alone it is read as thousands; $decimal, the mark the whole
 * column is written with (erp_bank_decimal_mark(), includes/erp/bank_guess.php),
 * settles it. An amount that reads one way only is read that way whatever
 * the mark.
 *
 * @param string $text
 * @param string $decimal  comma | point, '' when it is not known
 * @return int|null  kurus, signed; null when it is not a number
 */
function erp_bank_amount($text, $decimal = '')
{
    $text = trim((string) $text);

    if ($text === '') {
        return null;
    }

    // The sign is read around the number, not only at the ends of the text:
    // a currency word or sign often stands in front of the minus. After the
    // number a minus counts right after the last digit (1.234,56- USD) and
    // at the very end of the text (1.234,56 TL-).
    $before = (string) preg_replace('/\d.*$/su', '', $text);
    $after = (string) preg_replace('/^.*\d/su', '', $text);
    $before = (string) preg_replace('/\((?=[^()\d]*\p{L})[^()]*\)/u', ' ', $before);
    $negative = (preg_match('/[-−–—]/u', $before) === 1)
        || (preg_match('/^\s*\(?[-−–—]|[-−–—]\)?\s*$/u', $after) === 1)
        || ((strpos($before, '(') !== false) && (strpos($after, ')') !== false));
    $digits = erp_bank_amount_digits($text);

    if ($digits === '') {
        return null;
    }

    // strrpos() gives false for a separator that is not there, and
    // max(false, 0) is false: a separator at position 0 (.50) was lost.
    $comma = strrpos($digits, ',');
    $point = strrpos($digits, '.');
    $at = max(($comma === false) ? -1 : $comma, ($point === false) ? -1 : $point);
    if (($at >= 0) && ((strlen($digits) - $at - 1) <= 2) && (strlen($digits) - $at - 1 > 0)) {
        $whole = preg_replace('/[.,]/', '', substr($digits, 0, $at));
        $fraction = str_pad(substr($digits, $at + 1), 2, '0');
    } elseif (($at >= 0) && ((strlen($digits) - $at - 1) > 2)
        && ((($decimal === 'comma') && ($at === $comma)) || (($decimal === 'point') && ($at === $point)))
        && (substr_count($digits, $digits[$at]) === 1)) {
        // Three decimals or more, rounded to two digit by digit: the sum
        // is never held as a float.
        $whole = preg_replace('/[.,]/', '', substr($digits, 0, $at));
        $fraction = (int) substr($digits, $at + 1, 2) + (((int) $digits[$at + 3] >= 5) ? 1 : 0);
    } else {
        $whole = preg_replace('/[.,]/', '', $digits);
        $fraction = '00';
    }

    $kurus = ((int) $whole) * 100 + (int) $fraction;

    return $negative ? -$kurus : $kurus;
}

/**
 * The number of an amount's text, digits and separators only: from a
 * separator right before its first digit (.50) to its last digit. The dots
 * of a currency written T.L. or TL. after it are no separators; taken as
 * one, 1.234,56 T.L. read as 123.456,00.
 *
 * @param string $text
 * @return string  '' when the text has no digit
 */
function erp_bank_amount_digits($text)
{
    return (preg_match('/[.,]?\d(?:.*\d)?/su', (string) $text, $number) === 1) ? (string) preg_replace('/[^0-9.,]/', '', $number[0]) : '';
}

/**
 * What a statement keeps in raw_rows until its columns are chosen: a CSV's
 * lines under 'csv', split each time they are read (erp_bank_statement_rows()),
 * or a workbook's rows of cells, with the currencies its title block named
 * (erp_bank_title_currencies()) where it had any: the block itself is not kept.
 *
 * @param array $read  erp_bank_read_file()'s result
 * @return string  JSON
 */
function erp_bank_statement_raw($read)
{
    return isset($read['csv_lines'])
        ? json_encode(array('csv' => array_values((array) $read['csv_lines'])), JSON_UNESCAPED_UNICODE)
        : json_encode(!empty($read['named']) ? array('rows' => $read['rows'], 'named' => $read['named']) : $read['rows'], JSON_UNESCAPED_UNICODE);
}

/**
 * Whether a statement's raw_rows hold a CSV's lines, which can be split again.
 *
 * @param string|null $raw_rows
 * @return bool
 */
function erp_bank_statement_is_csv($raw_rows)
{
    $raw = json_decode((string) $raw_rows, true);

    return is_array($raw) && isset($raw['csv']) && is_array($raw['csv']);
}

/**
 * A statement's rows of cells, as the column screen shows them and the
 * build reads them: a CSV's kept lines split on the chosen separator, the
 * bank's title block cut off again (the heading can move with the split). A
 * workbook, or a CSV taken in before the lines were kept, holds its cells
 * already and comes back as it is.
 *
 * @param string|null $raw_rows
 * @param mixed       $separator_key  A name from erp_bank_csv_separators()
 * @return array
 */
function erp_bank_statement_rows($raw_rows, $separator_key)
{
    $raw = json_decode((string) $raw_rows, true);

    if (!is_array($raw)) {
        return array();
    }

    if (!array_key_exists('csv', $raw)) {
        return (isset($raw['rows']) && is_array($raw['rows'])) ? $raw['rows'] : $raw;
    }

    if (!is_array($raw['csv'])) {
        return array();
    }

    return erp_bank_rows_from_heading(erp_bank_csv_split($raw['csv'], erp_bank_csv_separator_char($separator_key)));
}

/**
 * The columns a statement starts with when its bank account has none remembered.
 *
 * @return array
 */
function erp_bank_default_mapping()
{
    return array('header' => true, 'date' => -1, 'description' => -1, 'amount' => -1, 'debit' => -1, 'credit' => -1, 'direction' => -1, 'balance' => -1, 'currency' => -1, 'date_order' => '', 'separator' => 'auto');
}

/**
 * A statement's stored columns, or the defaults.
 *
 * @param array $statement
 * @return array
 */
function erp_bank_statement_mapping($statement)
{
    $mapping = json_decode((string) ($statement['mapping'] ?? ''), true);

    return is_array($mapping) ? $mapping : erp_bank_default_mapping();
}

/**
 * Split a statement's kept lines on another separator: the name is stored
 * with its columns, so the column screen shows the new split and the build
 * reads it, and the next statement of the bank account starts with it.
 *
 * @param int    $statement_id
 * @param string $separator_key
 * @return bool
 */
function erp_bank_statement_set_separator($statement_id, $separator_key)
{
    $statement = erp_bank_statement($statement_id);

    if (($statement === null) || ((string) $statement['status'] !== 'mapping') || !erp_bank_statement_is_csv($statement['raw_rows'])) {
        return false;
    }

    $mapping = erp_bank_statement_mapping($statement);
    $mapping['separator'] = erp_bank_csv_separator_key($separator_key);

    return db("UPDATE erp_bank_statements SET mapping = '" . escape(json_encode($mapping)) . "'
        WHERE id = '" . (int) $statement['id'] . "' AND status = 'mapping'") !== false;
}

/**
 * The till kinds a bank sends a statement for: a bank account, a card
 * terminal and a credit card. A cash drawer and a cheque portfolio have none.
 *
 * @return string[]
 */
function erp_bank_statement_kinds()
{
    return array('bank', 'pos', 'credit_card');
}

/**
 * The WHERE condition on erp_cash_accounts.kind for the tills a statement
 * can be taken into.
 *
 * @param string $alias  Table alias with its dot, or ''
 * @return string
 */
function erp_bank_statement_kinds_sql($alias = '')
{
    return $alias . "kind IN ('" . implode("', '", erp_bank_statement_kinds()) . "')";
}

/**
 * Take a file in for a bank account: the statement row, with its lines (a
 * CSV) or cells (a workbook) kept until the columns are chosen.
 *
 * @param int    $cash_account_id
 * @param string $path
 * @param string $file_name
 * @param int    $user_id
 * @param int    $sheet  which sheet of a workbook, 0 for the first
 * @param string $encoding the character set picked for a CSV, '' for none
 * @param array|null $set  set to what a CSV was read as (pg_csv_read_state())
 * @return array ['success' => bool, 'id' => int, 'error' => string]
 */
function erp_bank_statement_upload($cash_account_id, $path, $file_name, $user_id, $sheet = 0, $encoding = '', &$set = null)
{
    if (!erp_bank_import_ready()) {
        return array('success' => false, 'id' => 0, 'error' => lang('Bank statements come with the software update; run the update to use them.'));
    }

    $till = db_item("SELECT id FROM erp_cash_accounts WHERE id = '" . (int) $cash_account_id . "' AND is_active = 1 AND " . erp_bank_statement_kinds_sql() . " LIMIT 1");

    if (!is_array($till)) {
        return array('success' => false, 'id' => 0, 'error' => lang('Choose the bank account.'));
    }

    $read = erp_bank_read_file($path, $file_name, $sheet, $encoding, $set);

    if ($read['error'] !== '') {
        return array('success' => false, 'id' => 0, 'error' => $read['error']);
    }

    // A file with nothing a bank writes (a text file, a contact list) stayed
    // in the list for good as "Columns to choose".
    if (!erp_bank_read_has_movement($read)) {
        $year = erp_bank_other_calendar($read);

        if ($year !== '') {
            return array('success' => false, 'id' => 0, 'error' => lang(array(
                'string' => 'The dates of this file are of another calendar (year {var:1}). Download the statement again with dates such as {var:2}, and take that file in.',
                'vars' => array($year, date('Y-m-d')),
            )));
        }

        return array('success' => false, 'id' => 0, 'error' => lang('The file holds no line with a date and an amount. Take in the statement the bank gave you.'));
    }

    // The columns chosen for this bank account last time are offered again.
    $last = db_value("SELECT mapping FROM erp_bank_statements WHERE cash_account_id = '" . (int) $cash_account_id . "' AND mapping IS NOT NULL ORDER BY id DESC LIMIT 1");

    $ok = db("INSERT INTO erp_bank_statements SET
            cash_account_id = '" . (int) $cash_account_id . "',
            file_name = '" . escape(mb_substr(basename((string) $file_name), 0, 150)) . "',
            status = 'mapping',
            raw_rows = '" . escape(erp_bank_statement_raw($read)) . "',
            mapping = " . (is_string($last) && ($last !== '') ? "'" . escape($last) . "'" : "NULL") . ",
            created_by = '" . (int) $user_id . "',
            created_at = UNIX_TIMESTAMP()");

    return ($ok === false)
        ? array('success' => false, 'id' => 0, 'error' => erp_db_error())
        : array('success' => true, 'id' => (int) mysqli_insert_id(db::$con), 'error' => '');
}

/**
 * Whether a file read by erp_bank_read_file() holds at least one dated
 * amount (erp_bank_cells_are_movement()). A CSV counts when any separator
 * the column screen offers reads one, since the operator may pick another
 * split than the guess.
 *
 * @param array $read  erp_bank_read_file()'s result
 * @return bool
 */
function erp_bank_read_has_movement($read)
{
    $splits = array();

    if (isset($read['csv_lines'])) {
        foreach (erp_bank_csv_separators() as $separator) {
            if ($separator !== '') {
                $splits[] = erp_bank_csv_split((array) $read['csv_lines'], $separator);
            }
        }
    } else {
        $splits[] = (array) ($read['rows'] ?? array());
    }

    foreach ($splits as $rows) {
        foreach ($rows as $cells) {
            if (erp_bank_cells_are_movement($cells)) {
                return true;
            }
        }
    }

    return false;
}

/**
 * Why a statement cannot be deleted, or ''.
 *
 * A recorded line wrote a till movement for it and a matched line points at
 * one: deleting the statement would cut the movement off from the bank line
 * it came from. New and set-aside lines go with the statement.
 *
 * @param array  $lines     erp_bank_statement_lines rows: doc_date, amount, status
 * @param string $currency  the bank account's currency
 * @return string
 */
function erp_bank_statement_delete_refusal($lines, $currency)
{
    $kept = array();

    foreach ((array) $lines as $line) {
        if (in_array((string) ($line['status'] ?? ''), array('recorded', 'matched'), true)) {
            $kept[] = prepare_form_data_for_output((string) $line['doc_date'], 'date', false) . ' ' . erp_money_out_currency((int) $line['amount'], (string) $currency);
        }
    }

    if (!$kept) {
        return '';
    }

    return lang(array(
        'string' => 'The statement cannot be deleted: these lines are recorded or matched to the books: {var:1}',
        'vars' => implode('; ', $kept),
    ));
}

/**
 * Delete a statement with its new and set-aside lines, when none of its
 * lines is recorded or matched (erp_bank_statement_delete_refusal()).
 *
 * @param int $statement_id
 * @return array ['success' => bool, 'error' => string]
 */
function erp_bank_statement_delete($statement_id)
{
    $statement = erp_bank_statement($statement_id);

    if ($statement === null) {
        return array('success' => false, 'error' => lang('The statement could not be found.'));
    }

    if (!erp_tx_begin()) {
        return array('success' => false, 'error' => erp_tx_error());
    }

    // The statement first: a build running now holds it until its lines
    // are in and matched, and they are then read below.
    db_value("SELECT id FROM erp_bank_statements WHERE id = '" . (int) $statement['id'] . "' LIMIT 1 FOR UPDATE");

    // Locked, so a line recorded at the same moment is either seen here or
    // finds its statement gone.
    $lines = (array) db_items("SELECT id, doc_date, amount, status FROM erp_bank_statement_lines
        WHERE statement_id = '" . (int) $statement['id'] . "' ORDER BY doc_date ASC, id ASC FOR UPDATE");

    if (($refusal = erp_bank_statement_delete_refusal($lines, (string) $statement['till_currency'])) !== '') {
        erp_tx_rollback();
        return array('success' => false, 'error' => $refusal);
    }

    $ok = (db("DELETE FROM erp_bank_statement_lines WHERE statement_id = '" . (int) $statement['id'] . "' AND status IN ('new', 'ignored')") !== false)
        && (db("DELETE FROM erp_bank_statements WHERE id = '" . (int) $statement['id'] . "'") !== false);

    if (!$ok) {
        $error = erp_db_error();
        erp_tx_rollback();
        return array('success' => false, 'error' => $error);
    }

    if (!erp_tx_commit()) {
        $error = erp_db_error();
        erp_tx_rollback();
        return array('success' => false, 'error' => $error);
    }

    return array('success' => true, 'error' => '');
}

/**
 * One statement with its bank account.
 *
 * @param int $id
 * @return array|null
 */
function erp_bank_statement($id)
{
    if (!erp_bank_import_ready()) {
        return null;
    }

    $row = db_item("SELECT s.*, c.name AS till_name, c.currency AS till_currency, c.kind AS till_kind
        FROM erp_bank_statements s
        LEFT JOIN erp_cash_accounts c ON c.id = s.cash_account_id
        WHERE s.id = '" . (int) $id . "' LIMIT 1");

    return is_array($row) ? $row : null;
}

/**
 * One row of a statement as the chosen columns read it: what the build
 * stores and what the column screen's preview shows. Pure.
 *
 * A single amount column is signed by its Direction column where one is
 * chosen, by the letters beside its amounts where the sign is 'letters', else
 * by what a plus means in it. A letter that is no currency and was given no
 * side is never passed over: the row is not read.
 *
 * @param array $cells
 * @param array $mapping  erp_bank_statement_build()'s; 'letters' false reads
 *                        the bare numbers, to look for what is to be asked
 * @return array|null  ['date' => Y-m-d, 'amount' => kurus, signed, 'description' => string];
 *                     null for a row without a date or an amount, or
 *                     with a direction or a letter that was given no side
 */
function erp_bank_line_read($cells, $mapping)
{
    $cells = (array) $cells;
    $cell = function ($name) use ($cells, $mapping) {
        $at = isset($mapping[$name]) ? (int) $mapping[$name] : -1;

        return ($at >= 0) ? (string) ($cells[$at] ?? '') : '';
    };

    $date = erp_bank_date($cell('date'), (string) ($mapping['date_order'] ?? ''));

    if ($date === '') {
        return null;
    }

    $decimal = (string) ($mapping['decimal'] ?? '');
    $letters = $mapping['letters'] ?? array();
    // in | out, '' without a letter, null for one nobody mapped.
    $letter = function ($text) use ($letters) {
        if (($letters === false) || (preg_match('/\p{L}/u', $text) !== 1)) {
            return '';
        }

        require_once(__DIR__ . '/bank_letters.php');

        return erp_bank_letter_side($text, (array) $letters);
    };

    if ((int) ($mapping['amount'] ?? -1) >= 0) {
        $amount = erp_bank_amount($cell('amount'), $decimal);
        $side = ($amount !== null) ? $letter($cell('amount')) : '';
        $by_letters = ((string) ($mapping['sign'] ?? '') === 'letters');

        // A side the choices do not read, or one still open.
        if (($side === null) || (($side !== '') && !$by_letters)) {
            return null;
        }

        if (($amount !== null) && $by_letters) {
            require_once(__DIR__ . '/bank_side.php');
            $side = erp_bank_line_side($cells, $mapping);
            $amount = ($side === '') ? null : erp_bank_side_amount($amount, $side, (string) ($mapping['minus'] ?? '') === 'turn');
        } elseif (($amount !== null) && ((int) ($mapping['direction'] ?? -1) >= 0)) {
            require_once(__DIR__ . '/bank_side.php');
            $side = erp_bank_direction_side($cells, $mapping);
            $amount = ($side === '') ? null : erp_bank_side_amount($amount, $side, (string) ($mapping['minus'] ?? '') === 'turn');
        } elseif (($amount !== null) && ((string) ($mapping['sign'] ?? '') === 'plus_out')) {
            $amount = -$amount;
        }
    } else {
        $amount = null;

        // The column says the side; a letter in the cell goes before it.
        // Both signs in one column: erp_bank_pair_back() told which is which.
        foreach (array('debit' => 'out', 'credit' => 'in') as $name => $way) {
            $sum = erp_bank_amount($cell($name), $decimal);

            if ($sum === null) {
                continue;
            }

            $side = $letter($cell($name));

            if ($side === null) {
                return null;
            }

            // A payment taken back stands in its own column under the other sign.
            if (($side === '') && ((string) ($mapping['back'][$name] ?? '') === (($sum < 0) ? 'minus' : 'plus'))) {
                $side = ($way === 'out') ? 'in' : 'out';
            }

            $amount = (int) $amount + ((($side !== '') ? $side : $way) === 'out' ? -abs($sum) : abs($sum));
        }
    }

    if (($amount === null) || ($amount === 0)) {
        return null;
    }

    return array('date' => $date, 'amount' => $amount, 'description' => mb_substr(trim($cell('description')), 0, 255));
}

/**
 * Turn the kept cells into lines with the columns chosen, matching each to
 * the till where the till already has it.
 *
 * @param int   $statement_id
 * @param array $mapping  header (bool), date_order (dmy | mdy | ymd | ydm, '' when no
 *                        date needs it), date, description, amount | debit + credit,
 *                        balance (column numbers, -1 for none); beside an amount
 *                        sign (plus_in | plus_out), or direction (a column) with
 *                        directions (value => in | out) and minus (repeat | turn,
 *                        '' when no amount has one), or the sign 'letters' for
 *                        amounts with the letter in their own cell; letters (a
 *                        letter beside an amount or a balance => in | out | none
 *                        for a currency),
 *                        decimal (comma | point, '' when no amount needs it),
 *                        separator (a name from erp_bank_csv_separators(), for a CSV),
 *                        currency (a column) with currencies (value => own | other, for
 *                        the ones that do not say it by themselves)
 * @return array ['success' => bool, 'added' => int, 'skipped' => int, 'matched' => int, 'error' => string,
 *               'others' => array currency => lines left out for it, not counted as skipped]
 */
function erp_bank_statement_build($statement_id, $mapping)
{
    $fail = function ($message) {
        return array('success' => false, 'added' => 0, 'skipped' => 0, 'matched' => 0, 'error' => $message, 'others' => array());
    };

    $statement = erp_bank_statement($statement_id);

    if (($statement === null) || ((string) $statement['status'] !== 'mapping')) {
        return $fail(lang('The statement could not be found.'));
    }

    $column = function ($name) use ($mapping) {
        return isset($mapping[$name]) ? (int) $mapping[$name] : -1;
    };

    if (($column('date') < 0) || (($column('amount') < 0) && ($column('debit') < 0) && ($column('credit') < 0))) {
        return $fail(lang('Choose the date column and the amount column (or the debit and credit columns).'));
    }

    // Which way the money went is never assumed: a purchase would be booked
    // as a collection.
    if (($column('amount') >= 0) && ($column('direction') < 0) && !in_array($mapping['sign'] ?? '', array('plus_in', 'plus_out', 'letters'), true)) {
        return $fail(lang('Choose what a plus in the amount column means.'));
    }

    $mapping['separator'] = erp_bank_csv_separator_key($mapping['separator'] ?? 'auto');

    if (!erp_tx_begin()) {
        return $fail(erp_tx_error());
    }

    // Claimed under the statement's row lock: two builds at once (two tabs)
    // both read it as waiting for its columns, and the second added every
    // line again under other columns' hashes or reset the line count to 0.
    // A delete waits here too, so it never leaves lines behind.
    $claimed = (string) db_value("SELECT status FROM erp_bank_statements WHERE id = '" . (int) $statement['id'] . "' LIMIT 1 FOR UPDATE");

    if ($claimed !== 'mapping') {
        erp_tx_rollback();
        return $fail(lang('The statement could not be found.'));
    }

    // The bank account is held until the commit, as a till posting holds it
    // (erp_cash_post()): two statements of one account built at once each
    // read a movement as not yet matched and matched it to a line each.
    $till_id = (int) $statement['cash_account_id'];
    db_value("SELECT id FROM erp_cash_accounts WHERE id = '" . $till_id . "' LIMIT 1 FOR UPDATE");

    $rows = erp_bank_statement_rows($statement['raw_rows'], $mapping['separator']);

    // The next file is asked whether its headings still say the same.
    require_once(__DIR__ . '/bank_guess.php');
    $mapping['headings'] = erp_bank_heading_marks($rows, $mapping);

    // A line of another currency would be booked one to one. What a value
    // of the Currency column, a heading or the title leaves open was asked.
    $mapping['named'] = erp_bank_statement_named($statement['raw_rows'], $mapping['separator']);
    $till_currency = (string) $statement['till_currency'];

    if (array_diff_key(erp_bank_currency_asked($rows, $mapping, $till_currency), array_intersect((array) ($mapping['currencies'] ?? array()), array('own', 'other')))) {
        erp_tx_rollback();
        return $fail(lang('Choose for every currency asked for whether it is the currency of the bank account.'));
    }

    $own = erp_bank_own_body($rows, $mapping, $till_currency);
    // What stood above this file's table says nothing of the next one.
    unset($mapping['named']);
    $others = $own['others'];
    $rows = $own['rows'];

    if ($others && !array_filter($rows, function ($cells) use ($mapping) {
        return erp_bank_row_is_line($cells, $mapping);
    })) {
        erp_tx_rollback();
        return $fail(erp_bank_no_own_line($others, $till_currency));
    }

    $added = 0;
    $skipped = 0;
    $line_no = 0;
    $seen = array();

    foreach ($rows as $cells) {
        $line = erp_bank_line_read($cells, $mapping);

        if ($line === null) {
            // A dated amount whose direction or letter was given no side is
            // not left out in silence.
            if (erp_bank_line_read($cells, array('letters' => false, 'direction' => -1, 'sign' => 'plus_in') + $mapping) !== null) {
                erp_tx_rollback();
                return $fail((($column('amount') >= 0) && ($column('direction') >= 0))
                    ? lang('Choose for every value of the direction column whether it is money in or money out.')
                    : lang('Choose for every letter beside the amounts whether it is money in or money out.'));
            }

            $skipped++;
            continue;
        }

        $date = $line['date'];
        $amount = $line['amount'];
        $description = $line['description'];
        $hash = erp_bank_line_hash($till_id, $date, $amount, $description, erp_bank_line_occurrence($seen, $till_id, $date, $amount, $description));
        $line_no++;

        $ok = db("INSERT IGNORE INTO erp_bank_statement_lines SET
                statement_id = '" . (int) $statement['id'] . "',
                cash_account_id = '" . $till_id . "',
                line_no = '" . $line_no . "',
                doc_date = '" . escape($date) . "',
                description = '" . escape($description) . "',
                amount = '" . (int) $amount . "',
                status = 'new',
                line_hash = '" . escape($hash) . "'");

        // A failed insert is no line taken in before: the statement would be
        // committed without it and the file then turned the line away.
        if ($ok === false) {
            $error = erp_db_error();
            erp_tx_rollback();
            return $fail($error);
        }

        if (mysqli_affected_rows(db::$con) === 1) {
            $added++;
        } else {
            $skipped++;
        }
    }

    $ok = db("UPDATE erp_bank_statements SET status = 'open', raw_rows = NULL,
            mapping = '" . escape(json_encode($mapping)) . "',
            line_count = '" . $added . "'
        WHERE id = '" . (int) $statement['id'] . "'");

    $matched = ($ok !== false) ? erp_bank_statement_match((int) $statement['id']) : 0;

    if (($ok === false) || !erp_tx_commit()) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    return array('success' => true, 'added' => $added, 'skipped' => $skipped, 'matched' => $matched, 'error' => '', 'others' => $others);
}

/**
 * The hash a statement line is known by: its bank account, day, amount and
 * words, and which occurrence of those it is in the file.
 *
 * The first occurrence hashes as lines always have (no suffix), so lines
 * taken in before this count existed still turn a re-upload away. A second
 * real line of the same day, amount and words (two transfer fees) gets "|2"
 * and is added; the same file, or an overlapping one that holds both, gives
 * the same hashes again and adds nothing.
 *
 * @param int    $till_id
 * @param string $date        Y-m-d
 * @param int    $amount      kurus, signed
 * @param string $description
 * @param int    $occurrence  1 for the first line that reads so in the file
 * @return string
 */
function erp_bank_line_hash($till_id, $date, $amount, $description, $occurrence = 1)
{
    $key = erp_bank_line_key($till_id, $date, $amount, $description);

    return sha1(((int) $occurrence > 1) ? $key . '|' . (int) $occurrence : $key);
}

/**
 * Count a line among the ones read from the same file so far: which
 * occurrence of its day, amount and words (letter case aside) it is.
 *
 * @param array  $seen        Counts so far, kept by the caller across the file
 * @param int    $till_id
 * @param string $date
 * @param int    $amount
 * @param string $description
 * @return int  1 for the first
 */
function erp_bank_line_occurrence(&$seen, $till_id, $date, $amount, $description)
{
    $key = erp_bank_line_key($till_id, $date, $amount, $description);
    $seen[$key] = ($seen[$key] ?? 0) + 1;

    return $seen[$key];
}

/**
 * The text a statement line's hash and its occurrence count are built from:
 * bank account, day, amount and lower-cased words, joined as the statement
 * build always joined them.
 *
 * The amount is not cast to int: past 2^31 kurus it is a float on 32-bit PHP,
 * and a cast would wrap it to another amount and change the hash of a line
 * stored before.
 *
 * @param int       $till_id
 * @param string    $date
 * @param int|float $amount
 * @param string    $description
 * @return string
 */
function erp_bank_line_key($till_id, $date, $amount, $description)
{
    return (int) $till_id . '|' . $date . '|' . $amount . '|' . mb_strtolower((string) $description);
}

/**
 * The till movement that is a statement line's money: the same till, way and
 * amount, within three days, not cancelled and on no other line. The nearest
 * date wins.
 *
 * @param array $line  erp_bank_statement_lines row: cash_account_id, doc_date, amount
 * @return int  erp_cash_transactions.id, 0 when there is none
 */
function erp_bank_line_movement($line)
{
    return (int) db_value("SELECT t.id FROM erp_cash_transactions t
        WHERE t.cash_account_id = '" . (int) $line['cash_account_id'] . "'
          AND t.direction = '" . (((int) $line['amount'] > 0) ? 'in' : 'out') . "'
          AND t.amount = '" . abs((int) $line['amount']) . "'
          AND t.doc_date BETWEEN DATE_SUB('" . escape($line['doc_date']) . "', INTERVAL 3 DAY) AND DATE_ADD('" . escape($line['doc_date']) . "', INTERVAL 3 DAY)
          AND t.doc_type <> 'cancel'
          AND NOT EXISTS (SELECT 1 FROM erp_cash_transactions r WHERE r.doc_type = 'cancel' AND r.doc_id = t.id)
          AND NOT EXISTS (SELECT 1 FROM erp_bank_statement_lines l WHERE l.cash_id = t.id)
        ORDER BY ABS(DATEDIFF(t.doc_date, '" . escape($line['doc_date']) . "')) ASC, t.id ASC
        LIMIT 1");
}

/**
 * Which till movement each statement line stands on: the same way and amount,
 * at most three days apart, a movement for one line only. As many lines as can
 * be are given one; among those choices the days between them add up to the
 * least, and a tie goes to the line and the movement read first. Pure.
 *
 * Each line used to take the nearest free movement in turn. Sales of one price
 * that the bank or the card provider books days later then took each other's,
 * and the last lines were left with none, though the books had them all.
 *
 * @param array $lines      rows: id, doc_date, amount (signed)
 * @param array $movements  rows: id, doc_date, amount, direction (in | out)
 * @return array line id => movement id
 */
function erp_bank_pair_lines($lines, $movements)
{
    $by_day = function ($a, $b) {
        return ($a['day'] - $b['day']) ?: ($a['id'] - $b['id']);
    };
    $row = function ($row) {
        return array('id' => (int) $row['id'], 'day' => (int) round(strtotime($row['doc_date'] . ' UTC') / 86400));
    };
    $groups = array();

    // The amount is compared as text: a cast would wrap a large one on
    // 32-bit PHP.
    foreach ((array) $lines as $line) {
        $amount = (string) $line['amount'];
        $out = (substr($amount, 0, 1) === '-');
        $groups[($out ? 'out|' : 'in|') . ltrim($amount, '-')]['lines'][] = $row($line);
    }

    foreach ((array) $movements as $movement) {
        $key = $movement['direction'] . '|' . $movement['amount'];

        if (isset($groups[$key])) {
            $groups[$key]['movements'][] = $row($movement);
        }
    }

    $pairs = array();

    foreach ($groups as $group) {
        if (empty($group['movements'])) {
            continue;
        }

        usort($group['lines'], $by_day);
        usort($group['movements'], $by_day);

        $left = $group['lines'];
        $right = $group['movements'];
        $width = count($right);
        $above = array_fill(0, $width + 1, 0);
        $steps = array();

        // Both sides in date order, the best pairing never crosses, so the
        // best of the first lines with the first movements builds the next. A
        // pair outweighs every day it could cost; the way back is kept a
        // character a cell.
        foreach ($left as $i => $line) {
            $best = array(0);
            $step = ' ';

            for ($j = 1; $j <= $width; $j++) {
                $apart = abs($line['day'] - $right[$j - 1]['day']);
                $value = $above[$j];
                $way = 'l';

                if ($best[$j - 1] > $value) {
                    $value = $best[$j - 1];
                    $way = 'm';
                }

                if (($apart <= 3) && ($above[$j - 1] + 100000 - $apart > $value)) {
                    $value = $above[$j - 1] + 100000 - $apart;
                    $way = 'p';
                }

                $best[$j] = $value;
                $step .= $way;
            }

            $above = $best;
            $steps[$i] = $step;
        }

        for ($i = count($left) - 1, $j = $width; ($i >= 0) && ($j > 0);) {
            $way = $steps[$i][$j];

            if ($way === 'p') {
                $pairs[$left[$i]['id']] = $right[$j - 1]['id'];
            }

            $i -= ($way === 'm') ? 0 : 1;
            $j -= ($way === 'l') ? 0 : 1;
        }
    }

    ksort($pairs);

    return $pairs;
}

/**
 * The movements the open lines of a statement stand on, read now
 * (erp_bank_pair_lines()). A cancel's reversing row and a cancelled movement
 * never happened at the bank, so neither is a candidate, nor is a movement
 * another line stands on.
 *
 * @param array $lines  erp_bank_statement_lines rows of one bank account
 * @return array line id => erp_cash_transactions.id
 */
function erp_bank_statement_pairs($lines)
{
    $open = array_values(array_filter((array) $lines, function ($line) {
        return (string) $line['status'] === 'new';
    }));

    if (!$open) {
        return array();
    }

    $days = array_column($open, 'doc_date');

    return erp_bank_pair_lines($open, (array) db_items("SELECT t.id, t.direction, t.amount, t.doc_date FROM erp_cash_transactions t
        WHERE t.cash_account_id = '" . (int) $open[0]['cash_account_id'] . "'
          AND t.doc_date BETWEEN DATE_SUB('" . escape(min($days)) . "', INTERVAL 3 DAY) AND DATE_ADD('" . escape(max($days)) . "', INTERVAL 3 DAY)
          AND t.doc_type <> 'cancel'
          AND NOT EXISTS (SELECT 1 FROM erp_cash_transactions r WHERE r.doc_type = 'cancel' AND r.doc_id = t.id)
          AND NOT EXISTS (SELECT 1 FROM erp_bank_statement_lines l WHERE l.cash_id = t.id)"));
}

/**
 * Match the statement's open lines to the till's movements
 * (erp_bank_statement_pairs()).
 *
 * @param int $statement_id
 * @param int $line_id  This line alone, 0 for all of them
 * @return int  Lines matched
 */
function erp_bank_statement_match($statement_id, $line_id = 0)
{
    $matched = 0;
    $only = (int) $line_id;

    foreach (erp_bank_statement_pairs(db_items("SELECT id, cash_account_id, doc_date, amount, status FROM erp_bank_statement_lines
        WHERE statement_id = '" . (int) $statement_id . "' AND status = 'new'")) as $line_id => $cash_id) {
        if (($only > 0) && ((int) $line_id !== $only)) {
            continue;
        }

        db("UPDATE erp_bank_statement_lines SET status = 'matched', cash_id = '" . (int) $cash_id . "' WHERE id = '" . (int) $line_id . "' AND status = 'new'");
        $matched++;
    }

    return $matched;
}

/**
 * Match lines whose movement was recorded after the statement was taken in:
 * a payout's transfer, say, is written with the statement in hand. Before,
 * only taking the lines in matched them, and such a line could be recorded a
 * second time or set aside, nothing else.
 *
 * @param array $statement  erp_bank_statement() row
 * @param int   $line_id    This line alone, 0 for all of them
 * @return array ['success' => bool, 'matched' => int, 'error' => string]
 */
function erp_bank_statement_match_again($statement, $line_id = 0)
{
    if (!erp_tx_begin()) {
        return array('success' => false, 'matched' => 0, 'error' => erp_tx_error());
    }

    // The till is held as the build holds it, so no two lines take one
    // movement.
    if (!erp_lock_rows('erp_cash_accounts', array((int) $statement['cash_account_id']))) {
        $error = erp_db_error();
        erp_tx_rollback();
        return array('success' => false, 'matched' => 0, 'error' => $error);
    }

    $matched = erp_bank_statement_match((int) $statement['id'], (int) $line_id);

    if (!erp_tx_commit()) {
        $error = erp_db_error();
        erp_tx_rollback();
        return array('success' => false, 'matched' => 0, 'error' => $error);
    }

    return array('success' => true, 'matched' => $matched, 'error' => '');
}

/**
 * A statement's lines, with the movement each one is matched or recorded as
 * and whether that movement was cancelled since (cash_cancelled).
 *
 * @param int $statement_id
 * @return array
 */
function erp_bank_statement_lines($statement_id)
{
    return (array) db_items("SELECT l.*, t.description AS cash_description, t.doc_type AS cash_doc_type, " . erp_account_copy_select('erp_cash_transactions', 't', 'a') . ",
            (l.cash_id > 0 AND EXISTS (SELECT 1 FROM erp_cash_transactions r WHERE r.doc_type = 'cancel' AND r.doc_id = l.cash_id)) AS cash_cancelled
        FROM erp_bank_statement_lines l
        LEFT JOIN erp_cash_transactions t ON t.id = l.cash_id
        LEFT JOIN erp_accounts a ON a.id = t.account_id
        WHERE l.statement_id = '" . (int) $statement_id . "'
        ORDER BY l.doc_date ASC, l.line_no ASC");
}

/**
 * The currency a bank account's lines are recorded in: the till's own when
 * foreign currencies are on, the store's otherwise (erp_bank_line_record()).
 *
 * @param string $till_currency
 * @return string
 */
function erp_bank_line_currency($till_currency)
{
    return (erp_fx_enabled() && ((string) $till_currency !== '')) ? strtoupper((string) $till_currency) : erp_base_currency();
}

/**
 * The query for the open invoices that amounts of statement lines close exactly.
 *
 * Only invoices: a return document has nothing to collect against it
 * (erp_invoice_open_amount()), and a receipt named after one is refused
 * (erp_post_receipt()). With foreign currencies on, only invoices in the
 * line's currency exactly, the same check erp_post_receipt() makes before it
 * posts; with them off the line is in the store's currency, and so has to be
 * the invoice (erp_fx_money_currency()): one booked one to one. Open is
 * what erp_invoice_open_amount() counts - the total less what was paid and
 * less the returns that are not cancelled (erp_invoice_returned_total()) - so
 * a partly returned invoice is matched by what it still asks for: open_amount
 * in each row. The invoice of an exchange order is matched by what its buyer
 * still owes (pg_order_short_asked()): the return pays the rest, which no line
 * brings.
 *
 * @param string $direction  sales | purchase
 * @param string $currency   The line's currency (erp_bank_line_currency())
 * @param bool   $fx_on      Whether foreign currencies are on (erp_fx_enabled())
 * @param int[]  $amounts    kurus, unsigned, at least one
 * @param string $which      A condition over erp_invoices i that names the
 *                           invoices in place of the amounts
 * @return string
 */
function erp_bank_open_invoice_query($direction, $currency, $fx_on, $amounts, $which = '')
{
    $code = preg_replace('/[^A-Z]/', '', strtoupper((string) $currency));
    $currency_rule = "
          AND " . ($fx_on ? "i.currency = '" . $code . "'" : "(i.currency IN ('', '" . $code . "') OR i.exchange_rate = 1)");
    $open = '(i.grand_total - i.paid_total - COALESCE(ret.returned, 0))';
    $order = '';

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_orders.php');

    if (((string) $direction !== 'purchase') && pg_order_return_paid_ready()) {
        $order = "
        LEFT JOIN orders o ON o.id = " . erp_invoice_one_order_sql('i') . " AND o.follows_kind = 'exchange' AND o.return_paid > 0";
        $open = "(CASE WHEN o.id IS NULL THEN " . $open . " ELSE LEAST(" . $open . ", " . pg_order_short_asked_sql('o') . ") END)";
    }

    // The returns are summed once per query rather than once per open
    // invoice; idx_parent_invoice holds every column the sum needs.
    return "SELECT i.id, i.account_id, " . $open . " AS open_amount FROM erp_invoices i
        LEFT JOIN (SELECT r.parent_invoice_id, SUM(r.grand_total) AS returned FROM erp_invoices r
            WHERE r.parent_invoice_id > 0
              AND r.doc_type = 'return'
              AND r.status <> 'cancelled'
            GROUP BY r.parent_invoice_id) ret ON ret.parent_invoice_id = i.id" . $order . "
        WHERE i.direction = '" . (((string) $direction === 'purchase') ? 'purchase' : 'sales') . "'
          AND i.doc_type = 'invoice'
          AND i.status IN ('issued', 'partially_paid')" . $currency_rule . "
          AND " . (($which !== '') ? $which : $open . " IN (" . implode(', ', array_map('intval', $amounts)) . ")");
}

/**
 * The open invoices of several orders of which some are paid through a
 * service, by what the customer still has to pay of them
 * (erp_overdue_unpaid_documents()): the sum the reminders ask for, and so the
 * one that comes. What the whole invoice asks for is found by the amounts.
 *
 * @param string $currency  As erp_bank_open_invoice_query() takes it
 * @param bool   $fx_on
 * @return array  its rows, open_amount that sum
 */
function erp_bank_open_shared_invoices($currency, $fx_on)
{
    if (!pg_schema_has('orders', 'paid_at')) {
        return array();
    }

    $rows = (array) db_items(erp_bank_open_invoice_query('sales', $currency, $fx_on, array(),
        erp_invoice_shared_sql('i') . ' AND ' . erp_invoice_has_order_sql('i', 'its_order.paid_at > 0')));
    $rows = array_map(function ($row) {
        return array('order_id' => 0, 'open' => (int) $row['open_amount']) + $row;
    }, $rows);
    $asked = array();

    foreach ($rows ? erp_overdue_unpaid_documents($rows, erp_overdue_orders($rows)) : array() as $row) {
        if ((int) $row['open'] < (int) $row['open_amount']) {
            $asked[] = array('id' => $row['id'], 'account_id' => $row['account_id'], 'open_amount' => (int) $row['open']);
        }
    }

    return $asked;
}

/**
 * The open invoices the lines of a statement may close, read together: one
 * query a direction and currency, on the first line that asks, for the
 * amounts of all the lines (erp_bank_open_invoice_query()).
 *
 * The answer stays what the first asking read, so one finder serves one
 * working out of the suggestions and is not kept past it. An invoice of
 * several orders is found by what its unpaid ones come to as well
 * (erp_bank_open_shared_invoices()).
 *
 * @param array $lines  erp_bank_statement_lines() rows
 * @return callable (direction, currency, fx_on, amount) => rows with id and account_id
 */
function erp_bank_open_invoice_finder($lines)
{
    $amounts = array('sales' => array(), 'purchase' => array());

    foreach ((array) $lines as $line) {
        $amounts[((int) $line['amount'] > 0) ? 'sales' : 'purchase'][abs((int) $line['amount'])] = true;
    }

    $read = array();

    return function ($direction, $currency, $fx_on, $amount) use ($amounts, &$read) {
        $key = $direction . '|' . $currency;

        if (!isset($read[$key])) {
            $read[$key] = array();

            $rows = (array) db_items(erp_bank_open_invoice_query($direction, $currency, $fx_on, array_keys($amounts[$direction] + array($amount => true))));

            foreach (array_merge($rows, ($direction === 'sales') ? erp_bank_open_shared_invoices($currency, $fx_on) : array()) as $row) {
                $read[$key][(int) $row['open_amount']][] = $row;
            }
        }

        return $read[$key][$amount] ?? array();
    };
}

/**
 * Text folded for comparing a bank line's words with an account's name:
 * Turkish İ, I, ı and i are one letter (pg_list_search_fold()), and ş, ç, ğ,
 * ö and ü become their ASCII letter, because banks write names in capitals
 * and often without Turkish letters ("MUSTERI"); the circumflex of â, î and
 * û is dropped the same way. A full stop after a letter is read away, as
 * banks write "LTD STI" and "AS" for "Ltd. Şti." and "A.Ş.": between single
 * letters nothing stands for it, elsewhere a space. Runs of space are one
 * space.
 * Never used for a line's stored key (erp_bank_line_key()).
 *
 * @param string $text
 * @return string
 */
function erp_bank_name_fold($text)
{
    $text = pg_list_search_fold(preg_replace('/\s+/u', ' ', trim((string) $text)));

    // A bank writes its capitals without the marks of any language: "Kâğıt"
    // stands there as "KAGIT", "Société Générale" as "SOCIETE GENERALE".
    $text = pg_transliterate_to_ascii($text);
    $text = preg_replace(array('/(?<!\p{L})(\p{L})\.(?=\p{L}(?!\p{L}))/u', '/(?<=\p{L})\./u', '/ {2,}/'), array('$1', ' ', ' '), $text);

    return trim((string) $text);
}

/**
 * Where a name stands in a bank line's words as whole words: a letter against
 * a letter at either end of it makes it part of another word ("Market" in
 * "SUPERMARKET"), and a digit against a digit part of another number
 * ("Daire 4" in "DAIRE 49"). A digit against a letter or a mark does not.
 * Pure.
 *
 * @param string $words  folded with erp_bank_name_fold()
 * @param string $name   folded alike
 * @return int[] The byte offsets it starts at
 */
function erp_bank_name_places($words, $name)
{
    $places = array();

    if ($name === '') {
        return $places;
    }

    for ($at = strpos($words, $name); $at !== false; $at = strpos($words, $name, $at + 1)) {
        $before = substr($words, 0, $at);
        $after = substr($words, $at + strlen($name));
        $joined = (preg_match('/^\p{L}/u', $name) && preg_match('/\p{L}\p{M}*$/Du', $before))
            || (preg_match('/\p{L}\p{M}*$/Du', $name) && preg_match('/^[\p{L}\p{M}]/u', $after))
            || (preg_match('/^\d/', $name) && preg_match('/\d$/D', $before))
            || (preg_match('/\d$/D', $name) && preg_match('/^\d/', $after));

        if (!$joined) {
            $places[] = $at;
        }
    }

    return $places;
}

/**
 * Whether a bank line's words name an account: its name, at least six
 * letters long, stands in them as whole words (erp_bank_name_places()).
 *
 * @param string $words  folded with erp_bank_name_fold()
 * @param string $name   folded alike
 * @return bool
 */
function erp_bank_line_names($words, $name)
{
    return (erp_bank_name_places($words, $name) !== array()) && (mb_strlen($name) >= 6);
}

/**
 * An account with what a bank line's words are compared with, so that a
 * statement works it out once an account and not once a line: its name folded
 * (name_fold), and its tax number as a line may hold it whole: at least ten
 * digits (tax_digits), or eight characters with a letter among them
 * (tax_mixed), '' where it has no such number. Pure.
 *
 * @param array $account  id, title, tax_number
 * @return array The account with the three keys
 */
function erp_bank_account_keys($account)
{
    $digits = preg_replace('/\D/', '', (string) ($account['tax_number'] ?? ''));
    $mixed = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) ($account['tax_number'] ?? '')));

    $account['name_fold'] = erp_bank_name_fold($account['title'] ?? '');
    $account['tax_digits'] = (strlen($digits) >= 10) ? $digits : '';
    $account['tax_mixed'] = ((strlen($mixed) >= 8) && preg_match('/[A-Z]/', $mixed)) ? $mixed : '';

    return $account;
}

/**
 * Which of the names found in a bank line stand there for themselves. A name
 * that lies inside a longer one ("Yılmaz İnşaat" in "Yılmaz İnşaat Ticaret")
 * gives way to it, unless the words hold it once more outside the longer one.
 * Two names that only share a word both stand.
 *
 * @param string $words  The line's description
 * @param array  $names  key => account name, each found by erp_bank_line_names()
 * @return array The keys of the names that stand for themselves
 */
function erp_bank_names_standing($words, $names)
{
    $words = erp_bank_name_fold($words);
    $names = array_map('erp_bank_name_fold', $names);
    $places = array();

    foreach (array_unique($names) as $name) {
        $starts = erp_bank_name_places($words, $name);

        if ($starts) {
            $places[$name] = $starts;
        }
    }

    $standing = array();

    foreach ($places as $name => $starts) {
        $name = (string) $name;
        $longer_names = array_filter(array_keys($places), function ($other) use ($name) {
            return ((string) $other !== $name) && (strpos((string) $other, $name) !== false);
        });

        foreach ($starts as $start) {
            $inside = false;

            foreach ($longer_names as $longer) {
                foreach ($places[$longer] as $from) {
                    $inside = $inside || (($from <= $start) && ($start + strlen($name) <= $from + strlen((string) $longer)));
                }
            }

            if (!$inside) {
                $standing[$name] = true;
                break;
            }
        }
    }

    return array_keys(array_filter($names, function ($name) use ($standing) {
        return isset($standing[$name]);
    }));
}

/**
 * The accounts whose name stands in a bank line's words for itself.
 *
 * @param string $words     The line's description
 * @param array  $accounts  erp_bank_account_keys() rows: id, title, status (active when left out)
 * @return array account id => whether it is active
 */
function erp_bank_accounts_named($words, $accounts)
{
    $names = array();
    $active = array();
    $folded = erp_bank_name_fold($words);

    foreach ((array) $accounts as $account) {
        if (erp_bank_line_names($folded, $account['name_fold'])) {
            $names[(int) $account['id']] = (string) $account['title'];
            $active[(int) $account['id']] = (($account['status'] ?? 'active') === 'active');
        }
    }

    return array_intersect_key($active, array_flip(erp_bank_names_standing($words, $names)));
}

/**
 * The accounts found in a bank line without the site's own: the one whose name
 * is the site's, or whose tax number is the seller's.
 *
 * @param array $found     account id => whether it is active
 * @param array $accounts  rows: id, title, tax_number
 * @param array $own       name and tax_number of the site's own company
 * @return array The rest of $found
 */
function erp_bank_accounts_not_own($found, $accounts, $own)
{
    if (!$found) {
        return array();
    }

    $own_name = erp_bank_name_fold($own['name'] ?? '');
    $own_tax = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) ($own['tax_number'] ?? '')));

    foreach ((array) $accounts as $account) {
        if (!isset($found[(int) $account['id']])) {
            continue;
        }

        $tax = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) ($account['tax_number'] ?? '')));

        if ((($own_name !== '') && (erp_bank_name_fold($account['title'] ?? '') === $own_name)) || (($own_tax !== '') && ($tax === $own_tax))) {
            unset($found[(int) $account['id']]);
        }
    }

    return $found;
}

/**
 * The account a bank line's words name: one whose tax number (at least ten
 * digits, or eight characters with a letter among them, as ATU12345675)
 * stands in them as a whole run, failing that the only one whose name stands in
 * them (erp_bank_line_names(), erp_bank_names_standing()). Two accounts with
 * that tax number, or two named, of one name or of different ones, name none:
 * "Record the suggested lines" would put the money on one of them unasked. A
 * tax number goes before every name: beside another account's name, the account
 * with the number is the answer and the other is not counted.
 *
 * A passive account counts among them, so its money never goes to an active
 * one by itself, but is never the answer. Every account the words may mean is
 * handed back beside the answer, so a line that names several is not read as
 * one that names nobody.
 *
 * A transfer line often names the sender and the receiver, so the site's own
 * account (its name is the site's, or its tax number the seller's) is left out
 * where another one is named, by a tax number or by a name; alone, as in a
 * transfer between own accounts, it is the answer.
 *
 * Before, the line's digits were joined before the tax number was looked
 * for, so a ten-digit number matched inside an eleven-digit one or across an
 * IBAN's groups, and the first account whose name appeared won, so
 * "Yılmaz İnşaat" took a line of "Yılmaz İnşaat Ticaret"; then the longest
 * name won, so "Ayşe Demir / Kaya Mobilya" went to the longer of the two.
 *
 * @param string $words     The line's description
 * @param array  $accounts  rows: id, title, tax_number, status (active when left out),
 *                          with erp_bank_account_keys() or without
 * @param array  $own       name and tax_number of the site's own company
 * @return array ['account_id' => int (0 for none), 'by' => tax | name | '',
 *               'accounts' => account id => whether it is active, all the words may mean]
 */
function erp_bank_line_account($words, $accounts, $own = array())
{
    $words = (string) $words;

    if ($words === '') {
        return array('account_id' => 0, 'by' => '', 'accounts' => array());
    }

    preg_match_all('/\d+/', $words, $runs);
    $runs = array_flip($runs[0]);
    preg_match_all('/[A-Z0-9]+/', strtoupper($words), $mixed_runs);
    $mixed_runs = array_flip($mixed_runs[0]);
    $taxed = array();

    if ($accounts && !isset(reset($accounts)['name_fold'])) {
        $accounts = array_map('erp_bank_account_keys', $accounts);
    }

    foreach ((array) $accounts as $account) {
        // No run is empty, so an account without such a number is not found.
        if (isset($runs[$account['tax_digits']]) || isset($mixed_runs[$account['tax_mixed']])) {
            $taxed[(int) $account['id']] = (($account['status'] ?? 'active') === 'active');
        }
    }

    $others = erp_bank_accounts_not_own($taxed, $accounts, $own);

    if ($others) {
        $taxed = $others;
    }

    $named = $others ? array() : erp_bank_accounts_named($words, $accounts);
    $named_others = erp_bank_accounts_not_own($named, $accounts, $own);

    // The own tax number alone gives way to another account's name.
    if ($taxed && !$named_others) {
        $one = (count($taxed) === 1) && reset($taxed);

        return array('account_id' => $one ? (int) key($taxed) : 0, 'by' => $one ? 'tax' : '', 'accounts' => $taxed);
    }

    $named = $named_others ? $named_others : $named;
    $one = (count($named) === 1) && reset($named);

    return array('account_id' => $one ? (int) key($named) : 0, 'by' => $one ? 'name' : '', 'accounts' => $named);
}

/**
 * Who an unmatched line is likely from: an account whose tax number, or
 * whose name, the bank wrote in the line, with the one open invoice of that
 * account the amount closes exactly (erp_bank_open_invoice_query()) if there
 * is one; where nobody is named, the one open invoice of any account. Where the words may
 * mean several accounts, only an invoice of theirs counts, and one of a passive
 * account is never offered: any other account's would take the money of a firm
 * the bank did name.
 *
 * @param array         $line
 * @param callable|null $open_invoices  erp_bank_open_invoice_finder() of the statement's lines; the line's own when null
 * @return array ['account_id' => int, 'invoice_id' => int, 'why' => string], and
 *               'alone' where the line names its account and the invoice: the
 *               same for the account without the invoice
 */
function erp_bank_line_suggestion($line, $open_invoices = null)
{
    static $accounts = null;
    static $till_currencies = array();

    if ($accounts === null) {
        $accounts = array_map('erp_bank_account_keys', (array) db_items("SELECT id, title, tax_number, status FROM erp_accounts"));
    }

    $words = (string) $line['description'];
    $none = array('account_id' => 0, 'invoice_id' => 0, 'why' => '');
    $named = erp_bank_line_account($words, $accounts, array(
        'name' => defined('ORGANIZATION_NAME') ? (string) ORGANIZATION_NAME : '',
        'tax_number' => defined('ERP_SELLER_VKN') ? (string) ERP_SELLER_VKN : '',
    ));

    // Named, but by passive accounts only.
    if (($named['account_id'] === 0) && $named['accounts'] && !array_filter($named['accounts'])) {
        return $none;
    }

    $fx_on = erp_fx_enabled();
    $currency = erp_base_currency();

    // The till's currency matters only when foreign currencies are on.
    if ($fx_on) {
        $till_id = (int) $line['cash_account_id'];

        if (!array_key_exists($till_id, $till_currencies)) {
            $till_currencies[$till_id] = (string) db_value("SELECT currency FROM erp_cash_accounts WHERE id = '" . $till_id . "' LIMIT 1");
        }

        $currency = erp_bank_line_currency($till_currencies[$till_id]);
    }

    $amount = abs((int) $line['amount']);
    $direction = ((int) $line['amount'] > 0) ? 'sales' : 'purchase';
    $open_invoices = $open_invoices ?? erp_bank_open_invoice_finder(array($line));
    $open = $open_invoices($direction, $currency, $fx_on, $amount);

    if ($named['accounts']) {
        $open = array_values(array_filter($open, function ($invoice) use ($named) {
            return isset($named['accounts'][(int) $invoice['account_id']]);
        }));
    }

    if ($named['account_id'] > 0) {
        $by_tax = ($named['by'] === 'tax');
        $alone = array('account_id' => $named['account_id'], 'invoice_id' => 0, 'why' => $by_tax ? lang('tax number in the line') : lang('name in the line'));

        return (count($open) !== 1) ? $alone : array(
            'account_id' => $named['account_id'],
            'invoice_id' => (int) $open[0]['id'],
            'why' => $by_tax ? lang('tax number in the line, and the one open invoice of this amount on that account') : lang('name in the line, and the one open invoice of this amount on that account'),
            'alone' => $alone,
        );
    }

    if (count($open) === 1) {
        if ($named['accounts']) {
            return empty($named['accounts'][(int) $open[0]['account_id']]) ? $none
                : array('account_id' => (int) $open[0]['account_id'], 'invoice_id' => (int) $open[0]['id'], 'why' => lang('the one open invoice of this amount among the accounts the line may mean'));
        }

        return array('account_id' => (int) $open[0]['account_id'], 'invoice_id' => (int) $open[0]['id'], 'why' => lang('the one open invoice of this amount'));
    }

    return $none;
}

/**
 * The suggestions of a whole statement, worked out once before any line is
 * recorded: one for each new line outside the locked books that has one. Each
 * line is asked on its own, so two lines of one amount can both point at the
 * one open invoice of that amount; the invoice goes to the first of them,
 * since recording it closes the invoice, and a later one keeps the account it
 * names, or is left without a suggestion where it names none. A line that
 * names nobody leaves the invoice to one that names the invoice's account,
 * wherever that stands: the money of a stranger would close it. A suggestion
 * of an account alone can go to several lines.
 *
 * A line whose money the books already have (erp_bank_statement_pairs()) gets
 * none: recording it would count the money twice. Neither does a line for an
 * account alone that is dated on or before that account's opening balance,
 * which may be without this money already; a person records it, warned.
 *
 * @param array    $lines   erp_bank_statement_lines() rows, in screen order
 * @param callable $suggest line, erp_bank_open_invoice_finder() => erp_bank_line_suggestion() shape
 * @param callable $locked  date => lock refusal text ('' when open)
 * @param callable $pairs   lines => line id => movement id
 * @param callable $opened  () => erp_openings_dates() shape
 * @return array line id => account_id, invoice_id, why
 */
function erp_bank_statement_suggestions($lines, $suggest = 'erp_bank_line_suggestion', $locked = 'erp_lock_refusal', $pairs = 'erp_bank_statement_pairs', $opened = 'erp_openings_dates')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_openings.php');
    $openings = null;
    $found = array();
    $claimed = array();
    $suggestions = array();
    $taken = array();
    $in_books = call_user_func($pairs, $lines);
    $open_invoices = erp_bank_open_invoice_finder(array_filter((array) $lines, function ($line) {
        return (string) $line['status'] === 'new';
    }));

    foreach ($lines as $line) {
        if (((string) $line['status'] !== 'new') || isset($in_books[(int) $line['id']]) || (call_user_func($locked, (string) $line['doc_date']) !== '')) {
            continue;
        }

        $suggestion = call_user_func($suggest, $line, $open_invoices);

        if ((int) $suggestion['account_id'] <= 0) {
            continue;
        }

        $found[] = array($line, $suggestion);

        if (isset($suggestion['alone'])) {
            $claimed[(int) $suggestion['invoice_id']] = true;
        }
    }

    foreach ($found as list($line, $suggestion)) {
        $invoice_id = (int) $suggestion['invoice_id'];

        if (!isset($suggestion['alone']) && (isset($claimed[$invoice_id]) || isset($taken[$invoice_id]))) {
            continue;
        }

        if (isset($taken[$invoice_id])) {
            $suggestion = $suggestion['alone'];
        }

        $invoice_id = (int) $suggestion['invoice_id'];

        if ($invoice_id === 0) {
            $openings = ($openings === null) ? call_user_func($opened) : $openings;

            if (erp_opening_covers_day((int) $suggestion['account_id'], (string) $line['doc_date'], $openings) !== '') {
                continue;
            }
        }

        if ($invoice_id > 0) {
            $taken[$invoice_id] = true;
        }

        unset($suggestion['alone']);
        $suggestions[(int) $line['id']] = $suggestion;
    }

    return $suggestions;
}

/**
 * How the accounts of a statement's suggestions are written on its buttons,
 * read together. The accounts of one name are listed together
 * (erp_account_labels()), so a name that several carry says which one.
 *
 * @param array $suggestions  erp_bank_statement_suggestions()
 * @return array account id => label, plain text
 */
function erp_bank_suggestion_labels($suggestions)
{
    return erp_account_labels(array_column($suggestions, 'account_id'));
}

/**
 * Record a line in the books: a collection or payment on an account, or an
 * expense paid from the bank.
 *
 * The line is claimed under its row lock in the same transaction as the
 * posting: two requests for one line (two tabs, or a line's own button while
 * "Record the suggested lines" runs) both read it as new and each posted the
 * money, so the till and the account counted it twice.
 *
 * @param int   $line_id
 * @param array $what     kind (account | expense), account_id, invoice_id, category_id,
 *                        exchange_rate (as typed, where no rate is recorded for the day)
 * @param int   $user_id
 * @return array ['success' => bool, 'error' => string]
 */
function erp_bank_line_record($line_id, $what, $user_id)
{
    $line = db_item("SELECT l.*, c.currency AS till_currency FROM erp_bank_statement_lines l
        LEFT JOIN erp_cash_accounts c ON c.id = l.cash_account_id
        WHERE l.id = '" . (int) $line_id . "' LIMIT 1");

    if (!is_array($line) || ((string) $line['status'] !== 'new')) {
        return array('success' => false, 'error' => lang('That line has already been dealt with.'));
    }

    if (!erp_tx_begin()) {
        return array('success' => false, 'error' => erp_tx_error());
    }

    // The till and the invoice first (erp_lock_rows()): a statement being
    // built holds the till while it writes lines.
    if (!erp_lock_rows('erp_cash_accounts', array((int) $line['cash_account_id']))
        || !erp_lock_rows('erp_invoices', array((int) ($what['invoice_id'] ?? 0)))) {
        $error = erp_db_error();
        erp_tx_rollback();
        return array('success' => false, 'error' => $error);
    }

    $claimed = db_value("SELECT id FROM erp_bank_statement_lines
        WHERE id = '" . (int) $line['id'] . "' AND status = 'new' LIMIT 1 FOR UPDATE");

    if ((int) $claimed !== (int) $line['id']) {
        erp_tx_rollback();
        return array('success' => false, 'error' => lang('That line has already been dealt with.'));
    }

    $done = erp_bank_line_post($line, $what, $user_id);

    if (!$done['success']) {
        erp_tx_rollback();
        return $done;
    }

    if ((db("UPDATE erp_bank_statement_lines SET status = 'recorded', cash_id = '" . (int) $done['cash_id'] . "' WHERE id = '" . (int) $line['id'] . "'") === false)
        || !erp_tx_commit()) {
        $error = erp_db_error();
        erp_tx_rollback();
        return array('success' => false, 'error' => $error);
    }

    return array('success' => true, 'error' => '');
}

/**
 * Whether a line waits for an exchange rate: its bank account is kept in
 * another currency than the store's and no rate is recorded for its day or
 * before it.
 *
 * @param string $till_currency
 * @param string $date  Y-m-d
 * @return bool
 */
function erp_bank_line_needs_rate($till_currency, $date)
{
    static $known = array();

    $currency = erp_bank_line_currency($till_currency);

    if ($currency === erp_base_currency()) {
        return false;
    }

    $key = $currency . '|' . $date;

    if (!isset($known[$key])) {
        $known[$key] = is_array(erp_fx_rate_for($currency, $date));
    }

    return !$known[$key];
}

/**
 * Post a claimed statement line, inside erp_bank_line_record()'s transaction.
 *
 * @param array $line     erp_bank_statement_lines row with till_currency
 * @param array $what     as erp_bank_line_record()
 * @param int   $user_id
 * @return array ['success' => bool, 'cash_id' => int, 'error' => string]
 */
function erp_bank_line_post($line, $what, $user_id)
{
    $amount = abs((int) $line['amount']);
    $base = erp_base_currency();
    $currency = erp_bank_line_currency((string) $line['till_currency']);
    $rate = array('rate' => 1.0, 'rate_date' => (string) $line['doc_date'], 'source' => 'base');

    if ($currency !== $base) {
        $typed = (string) ($what['exchange_rate'] ?? '');

        if (!erp_fx_rate_typed_ok($typed)) {
            return array('success' => false, 'error' => lang('Enter the exchange rate as a number.'));
        }

        $rate = erp_fx_rate_pick(erp_fx_rate_in($typed), erp_fx_rate_for($currency, (string) $line['doc_date']), (string) $line['doc_date']);

        if ($rate['missing']) {
            return array('success' => false, 'error' => lang(array('string' => 'No exchange rate is recorded for {var:1} on {var:2}. Run Update Exchange Rates or enter the rate.', 'vars' => array($currency, prepare_form_data_for_output((string) $line['doc_date'], 'date')))));
        }
    }

    $description = mb_substr(((string) $line['description'] !== '') ? (string) $line['description'] : lang('Bank statement line'), 0, 255);

    if ((string) ($what['kind'] ?? 'account') === 'expense') {
        if ((int) $line['amount'] > 0) {
            return array('success' => false, 'error' => lang('Money coming in is not an expense.'));
        }

        $saved = erp_expense_save(array(
            'expense_date' => (string) $line['doc_date'],
            'category_id' => (int) ($what['category_id'] ?? 0),
            'supplier' => '',
            'supplier_tax_number' => '',
            'document_no' => '',
            'description' => $description,
            'currency' => $currency,
            'exchange_rate' => $rate['rate'],
            'exchange_rate_date' => $rate['rate_date'],
            'exchange_rate_source' => $rate['source'],
            'amount' => $amount,
            'includes_tax' => true,
            'tax_rate' => 0,
            'tax_amount' => null,
            'tax_deductible' => false,
            'due_date' => '',
            'pay' => true,
            'cash_account_id' => (int) $line['cash_account_id'],
            'payment_method' => 'transfer',
            'paid_date' => (string) $line['doc_date'],
        ), (int) $user_id);

        if (empty($saved['success'])) {
            return array('success' => false, 'error' => (string) $saved['error']);
        }

        $cash_id = (int) db_value("SELECT cash_id FROM erp_expenses WHERE id = '" . (int) $saved['id'] . "' LIMIT 1");
    } else {
        $posted = erp_post_receipt(array(
            'direction' => ((int) $line['amount'] > 0) ? 'collection' : 'payment',
            'account_id' => (int) ($what['account_id'] ?? 0),
            'cash_account_id' => (int) $line['cash_account_id'],
            'amount' => $amount,
            'doc_date' => (string) $line['doc_date'],
            'currency' => $currency,
            'exchange_rate' => $rate['rate'],
            'exchange_rate_date' => $rate['rate_date'],
            'exchange_rate_source' => $rate['source'],
            'payment_method' => 'transfer',
            'description' => $description,
            'invoice_id' => (int) ($what['invoice_id'] ?? 0),
            'created_by' => (int) $user_id,
        ));

        if (empty($posted['success'])) {
            return array('success' => false, 'error' => (string) $posted['error']);
        }

        $cash_id = (int) $posted['cash_id'];
    }

    return array('success' => true, 'cash_id' => $cash_id, 'error' => '');
}

/**
 * Whether a line can go back to the open lines: a matched one (the wrong
 * movement of the same amount), or a recorded one whose movement was
 * cancelled since. A cancel takes the money out of the books while the bank
 * still shows it, and a line left recorded could never be recorded again.
 *
 * @param array $line  erp_bank_statement_lines() row: status, cash_id, cash_cancelled
 * @return bool
 */
function erp_bank_line_reopenable($line)
{
    $status = (string) ($line['status'] ?? '');

    if ($status === 'matched') {
        return true;
    }

    return ($status === 'recorded') && ((int) ($line['cash_id'] ?? 0) > 0) && !empty($line['cash_cancelled']);
}

/**
 * Match a line whose movement was cancelled to the one entered in its place.
 *
 * Cancelled and entered again on the right account, the money is in the
 * books: left open, the line was recorded once more and the till and the
 * account counted it twice.
 *
 * @param array $line  erp_bank_statement_lines row: id, cash_account_id, doc_date, amount
 * @return int  The movement it now stands on, 0 when there is none
 */
function erp_bank_line_rematch($line)
{
    $cash_id = erp_bank_line_movement($line);

    if ($cash_id > 0) {
        db("UPDATE erp_bank_statement_lines SET status = 'matched', cash_id = '" . $cash_id . "' WHERE id = '" . (int) $line['id'] . "' AND status = 'new'");
    }

    return $cash_id;
}

/**
 * Undo a line's match: the line goes back to the open lines and the till
 * movement can be matched again. One whose movement was cancelled goes to the
 * movement entered in its place, when there is one (erp_bank_line_rematch()). A recorded line goes back only when its
 * movement was cancelled (erp_bank_line_reopenable()); otherwise its
 * movement was written for it.
 *
 * @param int $line_id
 * @return bool  Whether a line was opened again
 */
function erp_bank_line_unmatch($line_id)
{
    $line = db_item("SELECT l.id, l.cash_account_id, l.doc_date, l.amount,
            EXISTS (SELECT 1 FROM erp_cash_transactions r WHERE r.doc_type = 'cancel' AND r.doc_id = l.cash_id) AS cancelled
        FROM erp_bank_statement_lines l
        WHERE l.id = '" . (int) $line_id . "' AND l.cash_id > 0 LIMIT 1");

    db("UPDATE erp_bank_statement_lines SET status = 'new', cash_id = 0
        WHERE id = '" . (int) $line_id . "'
          AND (status = 'matched'
            OR (status = 'recorded' AND EXISTS (SELECT 1 FROM erp_cash_transactions r WHERE r.doc_type = 'cancel' AND r.doc_id = erp_bank_statement_lines.cash_id)))");

    if (mysqli_affected_rows(db::$con) < 1) {
        return false;
    }

    if (is_array($line) && ((int) $line['cancelled'] === 1)) {
        erp_bank_line_rematch($line);
    }

    return true;
}

/**
 * Set a line aside, or bring it back.
 *
 * @param int  $line_id
 * @param bool $ignore
 * @return void
 */
function erp_bank_line_ignore($line_id, $ignore = true)
{
    db("UPDATE erp_bank_statement_lines SET status = '" . ($ignore ? 'ignored' : 'new') . "'
        WHERE id = '" . (int) $line_id . "' AND status = '" . ($ignore ? 'new' : 'ignored') . "'");
}

/**
 * The statements taken in, newest first, with how many lines are left.
 *
 * @return array
 */
function erp_bank_statements_list()
{
    if (!erp_bank_import_ready()) {
        return array();
    }

    return (array) db_items("SELECT s.id, s.cash_account_id, s.file_name, s.status, s.line_count, s.created_at, c.name AS till_name,
            (SELECT COUNT(*) FROM erp_bank_statement_lines l WHERE l.statement_id = s.id AND l.status = 'new') AS open_lines
        FROM erp_bank_statements s
        LEFT JOIN erp_cash_accounts c ON c.id = s.cash_account_id
        ORDER BY s.id DESC
        LIMIT 200");
}
