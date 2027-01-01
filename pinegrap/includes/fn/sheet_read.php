<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One sheet of a workbook (.xlsx, .ods or .xls) read a row at a time, for
 * the importers; also a bank's "export to Excel" that is an HTML table under
 * a workbook's name.
 *
 * pg_sheet_rows() is a generator: each step gives one row of the sheet, so
 * a large .xlsx or .ods is never held whole. A .xlsx is walked with the
 * preview's node-by-node helpers (includes/fn/office.php) but without its
 * row, column and string limits; an .ods has its content.xml streamed the
 * same way and keeps the importers' long-standing cell ceilings; an .xls
 * is a binary record stream, read whole by excel_reader2.php through the
 * guarded reader in includes/sheet_read_xls.php. An HTML table is parsed
 * whole by PHP's DOM, as data only: its cells' text, nothing fetched.
 *
 * A cell comes out typed, so each importer keeps its own rules for the text
 * it makes of it (pg_sheet_cell_text() is the product importer's):
 * array('t' => type, 'v' => string), type s (text), n (a number, as the file
 * writes it), b (a boolean, v '1' or '0'), d (a date: v is the day count
 * from 30 December 1899, a fraction of a day for a time alone) or e (an
 * error such as #DIV/0!). A date cell that holds an elapsed time of a day or
 * more ([h]:mm:ss, an .ods duration) also says 'elapsed' => true. A missing
 * cell is null.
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
 * The most an .ods file's content.xml may declare it unpacks to, in bytes:
 * the size the importers' earlier reader was allowed to hold whole, so a
 * file the importers took before is still taken.
 */
define('PG_SHEET_ODS_MAX_PART', 8 * 1024 * 1024);

/**
 * The most value cells an .ods sheet may make, every repeat of a repeated
 * row or column counted: an office application writes a value cell in 90 to
 * 150 bytes, so an honest content.xml at PG_SHEET_ODS_MAX_PART holds well
 * under one cell per 64 bytes, while a 1 KB file can ask for millions
 * (docs/memory/platform/ods-cell-ceiling.md).
 */
define('PG_SHEET_ODS_MAX_CELLS', PG_SHEET_ODS_MAX_PART / 64);

/**
 * The most cells an .ods sheet's used range may span, its last data row
 * times its last data column: the importers square every row to the widest.
 */
define('PG_SHEET_ODS_MAX_RANGE', 1024 * 1024);

/**
 * The last column a cell reference may name (ZZZ, past Excel's XFD): a
 * reference past it is a damaged file, not a row to pad out to millions of
 * cells.
 */
define('PG_SHEET_MAX_COLUMNS', 18278);

/**
 * The last row a .xlsx row may name (LibreOffice's largest sheets; Excel
 * stops at 1,048,576): a row past it is a damaged file, not a gap of
 * billions of empty rows for an importer to write out.
 */
define('PG_SHEET_MAX_ROWS', 16777216);

/**
 * The widest an HTML cell's colspan is taken, as browsers hold it (HTML's
 * table model): a larger number is cut to it, not refused.
 */
define('PG_SHEET_HTML_MAX_COLSPAN', 1000);

/**
 * The reader for a file name: xlsx (also .xlsm), ods, xls, or ''.
 *
 * @param string $file_name
 * @return string
 */
function pg_sheet_kind($file_name)
{
    $extension = strtolower((string) pathinfo((string) $file_name, PATHINFO_EXTENSION));

    if (($extension === 'xlsx') || ($extension === 'xlsm')) {
        return 'xlsx';
    }

    return in_array($extension, array('ods', 'xls'), true) ? $extension : '';
}

/**
 * The reader a workbook's bytes ask for, when its name asks for another: an
 * OLE compound file is an .xls, a zip with OpenDocument's spreadsheet
 * mimetype an .ods, any other zip holding a workbook a .xlsx (a zip is never
 * an .xls). Banks and older programs save a .xlsx under .xls, and an
 * operator renames files; Excel and LibreOffice open them by their content.
 * HTML (a table, or a page holding one) is html: Turkish banks' "export to
 * Excel" writes one and names it .xls. What the content does not name
 * (text, a damaged file, Excel 2003 XML) keeps $kind, whose reader refuses
 * it; an unknown $kind stays unknown, so a file named .html is not read.
 *
 * @param string $path the file on disk
 * @param string $kind pg_sheet_kind() of its name
 * @return string xlsx, ods, xls, html, or $kind
 */
function pg_sheet_file_kind($path, $kind)
{
    $kind = (string) $kind;

    if (!in_array($kind, array('xlsx', 'xlsm', 'ods', 'xls'), true)) {
        return $kind;
    }

    $handle = @fopen((string) $path, 'rb');
    $head = $handle ? (string) fread($handle, 1024) : '';

    if ($handle) {
        fclose($handle);
    }

    if (substr($head, 0, 8) === "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1") {
        return 'xls';
    }

    if (pg_sheet_head_is_html($head)) {
        return 'html';
    }

    if ((substr($head, 0, 4) !== "PK\x03\x04") || !class_exists('ZipArchive')) {
        return $kind;
    }

    $zip = new ZipArchive();

    if ($zip->open((string) $path) !== true) {
        return $kind;
    }

    $mimetype = $zip->getFromName('mimetype', 200);
    $workbook = ($zip->locateName('xl/workbook.xml') !== false) || ($zip->locateName('_rels/.rels') !== false);
    $zip->close();

    if (is_string($mimetype) && (strpos($mimetype, 'opendocument.spreadsheet') !== false)) {
        return 'ods';
    }

    if ($workbook || ($kind === 'xls')) {
        return ($kind === 'xlsm') ? 'xlsm' : 'xlsx';
    }

    return $kind;
}

/**
 * The rows of one sheet, one at a time: the key is the row number (1 for
 * the first), the value the row's cells from column A, a gap as null. Rows
 * with no cell are not given. A number whose format shows a currency has it
 * under 'currency', as the format writes it (pg_sheet_format_currency()).
 *
 * $error is set when the walk ends: '' when the whole sheet was read;
 * 'read' when the file could not be read (rows already given may be cut
 * short); 'large' when an .ods or an HTML table passed its ceilings;
 * 'sheet' when the workbook has no such sheet. A caller drops what it took
 * when $error is not ''.
 *
 * @param string $path  the file on disk
 * @param string $kind  pg_sheet_kind(): xlsx, ods or xls (the content may
 *                      make it html, pg_sheet_file_kind())
 * @param string $error see above
 * @param int    $sheet which sheet, 0 for the first
 * @param array  $hidden set before the first row to the rows (row number =>
 *                      true) and columns (0-based => true) the sheet hides;
 *                      only an .xls tells them, and every row is given
 * @return Generator
 */
function pg_sheet_rows($path, $kind, &$error, $sheet = 0, &$hidden = null)
{
    $error = '';
    $hidden = array('rows' => array(), 'columns' => array());
    $sheet = max(0, (int) $sheet);

    switch (pg_sheet_file_kind((string) $path, (string) $kind)) {
        case 'xlsx':
        case 'xlsm':
            yield from pg_sheet_xlsx_rows((string) $path, $sheet, $error);
            break;

        case 'ods':
            yield from pg_sheet_ods_rows((string) $path, $sheet, $error);
            break;

        case 'xls':
            yield from pg_sheet_xls_rows((string) $path, $sheet, $error, $hidden);
            break;

        case 'html':
            yield from pg_sheet_html_rows((string) $path, $sheet, $error);
            break;

        default:
            $error = 'read';
    }
}

/**
 * A cell as the text the product importer reads out of a CSV: a boolean as
 * 1 or 0, a date as Y-m-d (with the time of day when it has one), anything
 * else as it is.
 *
 * @param array|null $cell        a cell of pg_sheet_rows()
 * @param string     $time_format the date() format of a date with a time of day
 * @return string
 */
function pg_sheet_cell_text($cell, $time_format = 'Y-m-d H:i:s')
{
    if (!is_array($cell) || !isset($cell['t'], $cell['v'])) {
        return '';
    }

    if ($cell['t'] === 'd') {
        return pg_sheet_date_text($cell['v'], $time_format);
    }

    return (string) $cell['v'];
}

/**
 * A cell's text as pg_sheet_import_csv() writes it: pg_sheet_cell_text(),
 * but a time without a day as HH:MM:SS. As a date it stood on 30 December
 * 1899, and a text field kept "1899-12-30 01:59:07" for a runner's 1:59:07.
 * An elapsed time keeps all its hours (26:10:03).
 *
 * @param array|null $cell a cell of pg_sheet_rows()
 * @return string
 */
function pg_sheet_import_cell_text($cell)
{
    $elapsed = is_array($cell) && !empty($cell['elapsed']);

    if (!is_array($cell) || (($cell['t'] ?? '') !== 'd') || (!$elapsed && (((float) $cell['v'] < 0) || ((float) $cell['v'] >= 1)))) {
        return pg_sheet_cell_text($cell);
    }

    $seconds = (int) round((float) $cell['v'] * 86400);

    // The last half second of a day is no hour 24.
    if (!$elapsed) {
        $seconds = min($seconds, 86399);
    }

    return sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds, 60) % 60, $seconds % 60);
}

/**
 * A day count as a date: Y-m-d for a whole day, $time_format with a time of
 * day. Counted in UTC, so a server west of Greenwich does not move it a day
 * back.
 *
 * @param string|float $serial      days from 30 December 1899
 * @param string       $time_format
 * @return string
 */
function pg_sheet_date_text($serial, $time_format = 'Y-m-d H:i:s')
{
    $serial = (float) $serial;
    $stamp = (int) round(($serial - 25569) * 86400);

    return gmdate(($serial == floor($serial)) ? 'Y-m-d' : (string) $time_format, $stamp);
}

/**
 * A float as the shortest text that reads back as the same float.
 *
 * @param float $value
 * @return string
 */
function pg_sheet_float_text($value)
{
    $value = (float) $value;

    for ($digits = 15; $digits < 17; $digits++) {
        $text = sprintf('%.' . $digits . 'G', $value);

        if ((float) $text === $value) {
            return $text;
        }
    }

    return sprintf('%.17G', $value);
}

/**
 * A number's text as the sheet holds it: to 15 significant digits, as Excel
 * keeps and shows a number and as an .xls number is read. Excel writes a
 * formula's result with 17 (117.99999999999999 for 118,
 * 2.9999999999999999E-2 for 0.03), which an importer took into the record.
 * A whole number, a number of 15 digits or fewer, and one that 15 digits
 * would only write in exponent form stay as the file writes them. A small
 * number in exponent form (Excel stores 0.012 as 1.2E-2 and 0.00004 as
 * 4.0000000000000003E-5) is written out, as the importers read no exponent.
 *
 * @param string $text a number cell's value
 * @return string
 */
function pg_sheet_number_text($text)
{
    $text = (string) $text;

    if (!is_numeric($text) || !preg_match('/^\s*[+-]?(\d*)\.?(\d*)(?:([eE])[+-]?\d+)?\s*$/', $text, $match) || ((strpos($text, '.') === false) && !isset($match[3]))) {
        return $text;
    }

    // The significant digits: leading zeros are none, nor are trailing
    // zeros after the point.
    $digits = ltrim($match[1] . rtrim($match[2], '0'), '0');

    if (strlen($digits) <= 15) {
        return pg_sheet_small_number_text($text);
    }

    $short = sprintf('%.15G', (float) $text);

    return (!isset($match[3]) && (stripos($short, 'E') !== false)) ? $text : pg_sheet_small_number_text($short);
}

/**
 * A number with a negative exponent written out: 1.2E-2 as 0.012, 4E-5 as
 * 0.00004. Any other text, and one that would need more than 45 decimals,
 * stays as it is.
 *
 * @param string $text
 * @return string
 */
function pg_sheet_small_number_text($text)
{
    if (!preg_match('/^\s*([+-]?)(\d*)\.?(\d*)[eE]-(\d{1,3})\s*$/', (string) $text, $match) || ($match[2] . $match[3] === '')) {
        return (string) $text;
    }

    $places = (int) $match[4];

    if ($places + strlen($match[3]) > 45) {
        return (string) $text;
    }

    $digits = str_pad($match[2], $places + 1, '0', STR_PAD_LEFT);
    $at = strlen($digits) - $places;
    $whole = ltrim(substr($digits, 0, $at), '0');
    $rest = rtrim(substr($digits, $at) . $match[3], '0');
    $figure = (($whole === '') ? '0' : $whole) . (($rest === '') ? '' : '.' . $rest);

    return ((($match[1] === '-') && ($figure !== '0')) ? '-' : '') . $figure;
}

/**
 * How many digits a number format always shows when it is made only of 0
 * placeholders (a post code's 00000, a tax ID's 00000000000), with or
 * without fixed text around them ("TR"0000, \T\R0000, 00000-0000); 0 for
 * any other format, and for a single 0. A format with decimals, grouping,
 * sections, a colour or a condition is not one.
 *
 * @param string $code the number format code (Excel's)
 * @return int
 */
function pg_sheet_zero_digits($code)
{
    // Quoted and escaped text, and the dash, space and brackets Excel shows
    // as they are, are fixed text.
    $code = preg_replace('/"[^"]*"|\\\\./s', '', (string) $code);
    $code = str_replace(array('-', ' ', '(', ')'), '', $code);

    return preg_match('/^0{2,}$/', $code) ? strlen($code) : 0;
}

/**
 * The currency a number format shows beside the number: the text of
 * [$€-407] or [$USD], a quoted or an escaped text ("TL", \€), or a currency
 * sign written as it is. A krone, a leu and the like are told by the country
 * their format is of.
 *
 * Quoted text is given back whatever it says ("kg"): the caller judges it.
 *
 * @param string $code the number format code (Excel's)
 * @return string  '' for a format that shows none, or more than one
 */
function pg_sheet_format_currency($code)
{
    static $countries = array('41D' => 'SEK', '414' => 'NOK', '814' => 'NOK', '406' => 'DKK', '40F' => 'ISK', '418' => 'RON', '405' => 'CZK', '40E' => 'HUF', '415' => 'PLN');

    $code = (string) $code;
    $found = array();

    // A format without a digit is a text's or a date's.
    if (preg_match('/[0#?]/', $code) !== 1) {
        return '';
    }

    preg_match_all('/\[\$([^\]-]*)(?:-([0-9A-Fa-f]+))?\]|"([^"]*)"|\\\\(\p{Sc})|(\p{Sc})/u', $code, $matches, PREG_SET_ORDER);

    foreach ($matches as $match) {
        $text = trim($match[1] . ($match[3] ?? '') . ($match[4] ?? '') . ($match[5] ?? ''));
        $country = strtoupper(ltrim((string) ($match[2] ?? ''), '0'));

        if ((preg_match('/^\p{L}+\.?$/u', $text) === 1) && isset($countries[$country])) {
            $text = $countries[$country];
        }

        if (preg_match('/[\p{L}\p{Sc}]/u', $text) === 1) {
            $found[$text] = true;
        }
    }

    return (count($found) === 1) ? (string) key($found) : '';
}

/**
 * A whole-number cell as the text its format of zeros shows: the digits
 * padded with leading zeros to $digits (pg_sheet_zero_digits()); a number
 * already that long, any other cell and any other value as they are. The
 * padded value is text, so an importer keeps the zeros.
 *
 * @param array|null $cell   a cell of pg_sheet_rows()
 * @param int        $digits the digits the format shows
 * @return array|null
 */
function pg_sheet_zero_pad($cell, $digits)
{
    if (!is_array($cell) || !isset($cell['t'], $cell['v']) || ($cell['t'] !== 'n') || !preg_match('/^(-?)(\d+)$/', (string) $cell['v'], $match)) {
        return $cell;
    }

    if (strlen($match[2]) >= (int) $digits) {
        return $cell;
    }

    return array('t' => 's', 'v' => $match[1] . str_pad($match[2], (int) $digits, '0', STR_PAD_LEFT));
}

/* ---------------------------------------------------------------------------
   .xlsx
   --------------------------------------------------------------------------- */

/**
 * The rows of a .xlsx sheet (pg_sheet_rows()).
 *
 * The workbook, its relationships and the styles are read through
 * pg_office_xml(), whose 8 MB DOM ceiling they keep; the shared strings and
 * the sheet are walked node by node with no limit but the size the package
 * declares for them. Dates are known by the cell's number format
 * (pg_office_xlsx_date_styles()); a workbook counting from 1904 has its
 * dates moved to the 1900 count. A whole number whose format is a run of
 * zeros is padded to them (pg_sheet_xlsx_zero_styles()).
 *
 * @param string $path
 * @param int    $sheet
 * @param string $error
 * @return Generator
 */
function pg_sheet_xlsx_rows($path, $sheet, &$error)
{
    pg_office_load();

    if (!class_exists('ZipArchive') || !class_exists('XMLReader') || !class_exists('DOMDocument')) {
        $error = 'read';
        return;
    }

    $zip = new ZipArchive();

    if (!is_file($path) || ($zip->open($path) !== true)) {
        $error = 'read';
        return;
    }

    $sheets = array();

    foreach (pg_office_xlsx_sheets($zip, $refused) as $entry) {
        if ($entry['type'] === 'worksheet') {
            $sheets[] = $entry;
        }
    }

    $date_styles = ($refused === '') ? pg_office_xlsx_date_styles($zip, $refused) : array();
    $currency_styles = array();
    $zero_styles = ($refused === '') ? pg_sheet_xlsx_zero_styles($zip, pg_sheet_xlsx_part($zip, 'styles', 'xl/styles.xml'), $currency_styles) : array();
    $workbook = pg_sheet_xlsx_workbook($zip);
    $workbook_xml = (string) pg_zip_entry_contents($zip, $workbook['part'], PG_OFFICE_MAX_DOM, $unread);
    $date1904 = pg_office_xlsx_date1904($workbook_xml);
    $strings_part = pg_sheet_xlsx_part($zip, 'sharedstrings', 'xl/sharedStrings.xml');
    $zip->close();
    unset($workbook_xml);

    if ($refused !== '') {
        $error = ($refused === 'large') ? 'large' : 'read';
        return;
    }

    if (empty($sheets)) {
        $error = 'read';
        return;
    }

    if (!isset($sheets[$sheet])) {
        $error = 'sheet';
        return;
    }

    $strings = pg_office_xlsx_strings($path, $strings_part, false);

    if (!is_array($strings)) {
        $error = 'read';
        return;
    }

    $part = $sheets[$sheet]['part'];

    $reader = new XMLReader();

    // No further than the sheet's declared size (pg_zip_entry_uri()).
    if (!$reader->open(pg_zip_entry_uri($path, $part, max(0, pg_zip_entry_size($path, $part))), null, LIBXML_NONET)) {
        $error = 'read';
        return;
    }

    // A sheet cut at its declared size ends in a parser error; it is
    // answered below, not printed as a warning.
    $previous = libxml_use_internal_errors(true);
    $last_number = 0;

    while ($reader->read()) {
        if (($reader->nodeType !== XMLReader::ELEMENT) || ($reader->localName !== 'row')) {
            continue;
        }

        // The attribute is optional (ECMA-376): a row without it is where
        // its first cell's reference puts it (A3), else the one after the
        // last.
        $given = $reader->getAttribute('r');
        $numbered = ($given !== null) && ($given !== '');
        $number = $numbered ? (int) $given : ($last_number + 1);
        $depth = $reader->depth;
        $has_cells = !$reader->isEmptyElement;
        $row = array();
        $next_column = 0;

        // The row's own cells, each read node by node
        // (pg_office_xlsx_cell_parts()): a row is never built as a tree.
        while ($has_cells && $reader->read() && ($reader->depth > $depth)) {
            if (($reader->nodeType !== XMLReader::ELEMENT) || ($reader->depth !== $depth + 1) || ($reader->localName !== 'c')) {
                continue;
            }

            // A cell without its reference is the column after the last one.
            $reference = $reader->getAttribute('r');
            $column = (($reference !== null) && ($reference !== '')) ? pg_office_xlsx_column((string) $reference) : $next_column;
            $next_column = $column + 1;

            if (!$numbered && preg_match('/^\$?[A-Za-z]+\$?([1-9]\d*)$/', (string) $reference, $match)) {
                $number = (int) $match[1];
                $numbered = true;
            }

            if ($column >= PG_SHEET_MAX_COLUMNS) {
                $error = 'read';
                break 2;
            }

            $type = (string) $reader->getAttribute('t');
            $style = (int) $reader->getAttribute('s');
            $cell = pg_sheet_xlsx_cell($type, pg_office_xlsx_cell_parts($reader), $strings, $date_styles[$style] ?? false, $date1904);

            if (isset($zero_styles[$style])) {
                $cell = pg_sheet_zero_pad($cell, $zero_styles[$style]);
            }

            if (isset($currency_styles[$style]) && ($cell !== null) && ($cell['t'] === 'n')) {
                $cell['currency'] = $currency_styles[$style];
            }

            if ($cell === null) {
                continue;
            }

            while (count($row) < $column) {
                $row[] = null;
            }

            $row[$column] = $cell;
        }

        if (($number < 1) || ($number > PG_SHEET_MAX_ROWS)) {
            $error = 'read';
            break;
        }

        $last_number = $number;

        if (!empty($row)) {
            ksort($row);
            yield $number => $row;
        }
    }

    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    $reader->close();

    // A sheet that unpacks past its declared size is a damaged or doctored
    // file.
    if (pg_zip_entry_overran()) {
        $error = 'read';
    }
}

/**
 * The cell styles of a .xlsx whose number format is a run of zeros: style
 * index => the digits it shows (pg_sheet_zero_digits()). Only custom
 * formats can be one; no built-in format shows more than one 0 before the
 * point. The styles keep pg_office_xml()'s ceiling; an unread part gives
 * none.
 *
 * @param ZipArchive $zip
 * @param string     $part the styles part (pg_sheet_xlsx_part())
 * @return array
 */
function pg_sheet_xlsx_zero_styles($zip, $part = 'xl/styles.xml', &$currencies = array())
{
    pg_office_load();
    $currencies = array();

    if ((string) $part === '') {
        return array();
    }

    $styles = pg_office_xml($zip, (string) $part, $status);
    $zeros = array();

    if ($styles === null) {
        return $zeros;
    }

    $formats = array();
    $signs = array();

    foreach ($styles->getElementsByTagName('numFmt') as $format) {
        $digits = pg_sheet_zero_digits((string) $format->getAttribute('formatCode'));

        if ($digits > 0) {
            $formats[(int) $format->getAttribute('numFmtId')] = $digits;
        }

        $sign = pg_sheet_format_currency((string) $format->getAttribute('formatCode'));

        if ($sign !== '') {
            $signs[(int) $format->getAttribute('numFmtId')] = $sign;
        }
    }

    if (empty($formats) && empty($signs)) {
        return $zeros;
    }

    $index = 0;

    // Counted as pg_office_xlsx_date_styles() counts them.
    foreach ($styles->getElementsByTagName('cellXfs') as $xfs) {
        foreach ($xfs->getElementsByTagName('xf') as $xf) {
            $format_id = (int) $xf->getAttribute('numFmtId');

            if (isset($formats[$format_id])) {
                $zeros[$index] = $formats[$format_id];
            }

            if (isset($signs[$format_id])) {
                $currencies[$index] = $signs[$format_id];
            }

            $index++;
        }
    }

    return $zeros;
}

/**
 * Where a .xlsx keeps its workbook: the part the package's relationships
 * (_rels/.rels) name as its officeDocument, as Excel and PHPExcel find it;
 * xl/workbook.xml when they name none that is in the package. Its folder is
 * the base its own relationship targets are read against, and its
 * relationships part sits beside it (book/main.xml: book/_rels/main.xml.rels).
 *
 * @param ZipArchive $zip
 * @return array part, folder ('xl/', or '' for a part at the root), rels
 */
function pg_sheet_xlsx_workbook($zip)
{
    pg_office_load();

    $part = 'xl/workbook.xml';

    foreach (pg_office_rels($zip, '_rels/.rels') as $relationship) {
        if (($relationship['type'] !== 'officedocument') || $relationship['external']) {
            continue;
        }

        $named = pg_office_part_name('', $relationship['target']);

        if (($named !== '') && ($zip->locateName($named) !== false)) {
            $part = $named;
        }

        break;
    }

    $slash = strrpos($part, '/');
    $folder = ($slash === false) ? '' : substr($part, 0, $slash + 1);

    return array(
        'part'   => $part,
        'folder' => $folder,
        'rels'   => $folder . '_rels/' . substr($part, strlen($folder)) . '.rels',
    );
}

/**
 * A workbook-level part of a .xlsx (its shared strings, its styles) where
 * the workbook's relationships (pg_sheet_xlsx_workbook()) name it, as Excel and PHPExcel find it; the
 * usual name when they name none that is in the package; '' when there is
 * neither. Writers other than Excel and LibreOffice name these parts
 * otherwise (xl/SharedStrings.xml, xl/strings/Shared.xml).
 *
 * @param ZipArchive $zip
 * @param string     $type    the relationship type's last segment, in lower case (sharedstrings, styles)
 * @param string     $default the usual part name (xl/sharedStrings.xml)
 * @return string
 */
function pg_sheet_xlsx_part($zip, $type, $default)
{
    pg_office_load();

    $workbook = pg_sheet_xlsx_workbook($zip);

    foreach (pg_office_rels($zip, $workbook['rels']) as $relationship) {
        if (($relationship['type'] !== $type) || $relationship['external']) {
            continue;
        }

        $part = pg_office_part_name($workbook['folder'], $relationship['target']);

        if ($zip->locateName($part) !== false) {
            return $part;
        }
    }

    return ($zip->locateName($default) !== false) ? $default : '';
}

/**
 * One .xlsx cell, typed (pg_sheet_rows()), or null when it holds nothing.
 *
 * @param string $type     its t attribute
 * @param array  $parts    pg_office_xlsx_cell_parts()
 * @param array  $strings  the shared strings
 * @param string|bool $is_date what its number format shows
 *                         (pg_office_xlsx_format_kind()), false for no date
 *                         and no time
 * @param bool   $date1904 the workbook counts its days from 1904
 * @return array|null
 */
function pg_sheet_xlsx_cell($type, $parts, $strings, $is_date, $date1904)
{
    $value = (string) $parts['v'];

    switch ($type) {
        case 's':
            $index = (int) $value;

            return ($value === '') ? null : array('t' => 's', 'v' => isset($strings[$index]) ? (string) $strings[$index] : '');

        case 'inlineStr':
            $text = $parts['is'] ? (string) $parts['t'] : '';

            // Styled text comes as runs: <r><t> rather than <t>.
            if (($text === '') && $parts['r']) {
                $text = (string) $parts['runs'];
            }

            return $parts['is'] ? array('t' => 's', 'v' => $text) : null;

        case 'b':
            return ($value === '') ? null : array('t' => 'b', 'v' => ($value === '1') ? '1' : '0');

        case 'str':
            return ($value === '') ? null : array('t' => 's', 'v' => $value);

        case 'e':
            return ($value === '') ? null : array('t' => 'e', 'v' => $value);

        case 'd':
            // A strict workbook's ISO 8601 date (2026-11-17T10:30:00).
            $serial = pg_sheet_iso_serial($value);

            return ($serial === null) ? (($value === '') ? null : array('t' => 's', 'v' => $value)) : array('t' => 'd', 'v' => $serial);
    }

    if ($value === '') {
        return null;
    }

    if (!is_numeric($value)) {
        return array('t' => 's', 'v' => $value);
    }

    if ($is_date) {
        // An elapsed time counts its days as hours, whatever day the
        // workbook counts from.
        if (in_array($is_date, array('hours', 'hours_s'), true) && ((float) $value >= 1)) {
            return array('t' => 'd', 'v' => $value, 'elapsed' => true);
        }

        // A time alone (under one day) stays a fraction of a day; a date
        // of a workbook counting from 1904 moves to the 1900 count.
        return array('t' => 'd', 'v' => ($date1904 && ((float) $value >= 1)) ? pg_sheet_float_text((float) $value + 1462) : pg_sheet_excel_serial($value));
    }

    return array('t' => 'n', 'v' => pg_sheet_number_text($value));
}

/**
 * A day count of Excel's 1900 count as one from 30 December 1899. Excel
 * takes 1900 for a leap year, so its days 1 to 59 (1900-01-01 to
 * 1900-02-28) are a day later than that count makes them; its day 60, the
 * 29 February that never was, and every later day are as they are.
 *
 * @param string|float $value
 * @return string
 */
function pg_sheet_excel_serial($value)
{
    $serial = (float) $value;

    return (($serial >= 1) && ($serial < 60)) ? pg_sheet_float_text($serial + 1) : (string) $value;
}

/**
 * An ISO 8601 date, with or without a time of day, as a day count from 30
 * December 1899, or null when it is not one.
 *
 * @param string $text 2026-11-17 or 2026-11-17T10:30:00(.5)(Z)
 * @return string|null
 */
function pg_sheet_iso_serial($text)
{
    if (!preg_match('/^(-?\d{4,})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2})(?::(\d{2})(\.\d+)?)?)?(?:Z|[+-]\d{2}:?\d{2})?$/', trim((string) $text), $match)) {
        return null;
    }

    $stamp = gmmktime(
        isset($match[4]) ? (int) $match[4] : 0,
        isset($match[5]) ? (int) $match[5] : 0,
        isset($match[6]) ? (int) $match[6] : 0,
        (int) $match[2],
        (int) $match[3],
        (int) $match[1]
    );

    if ($stamp === false) {
        return null;
    }

    $seconds = (float) $stamp + (isset($match[7]) ? (float) $match[7] : 0.0);

    return pg_sheet_float_text(($seconds / 86400) + 25569);
}

/* ---------------------------------------------------------------------------
   .ods
   --------------------------------------------------------------------------- */

/**
 * The rows of an .ods sheet (pg_sheet_rows()).
 *
 * content.xml is streamed node by node, never held as a tree: a run of
 * empty cells or rows (LibreOffice fills each row to column 16,384 with
 * one) costs a step, and a repeated row or cell with a value is given once
 * for every repeat, counted against PG_SHEET_ODS_MAX_CELLS; the used range
 * is held to PG_SHEET_ODS_MAX_RANGE. Either ceiling passed ends the walk
 * with 'large'. A whole number whose number style shows leading zeros
 * (the cell's style, else its row's or its column's default) is padded to
 * them (pg_sheet_ods_zero_digits()).
 *
 * @param string $path
 * @param int    $sheet
 * @param string $error
 * @return Generator
 */
function pg_sheet_ods_rows($path, $sheet, &$error)
{
    if (!class_exists('ZipArchive') || !class_exists('XMLReader') || !is_file($path)) {
        $error = 'read';
        return;
    }

    $size = pg_zip_entry_size($path, 'content.xml');

    if ($size <= 0) {
        $error = 'read';
        return;
    }

    if ($size > PG_SHEET_ODS_MAX_PART) {
        $error = 'large';
        return;
    }

    $reader = new XMLReader();

    if (!$reader->open(pg_zip_entry_uri($path, 'content.xml', $size), null, LIBXML_NONET)) {
        $error = 'read';
        return;
    }

    $table_ns = 'urn:oasis:names:tc:opendocument:xmlns:table:1.0';
    $style_ns = 'urn:oasis:names:tc:opendocument:xmlns:style:1.0';
    $number_ns = 'urn:oasis:names:tc:opendocument:xmlns:datastyle:1.0';
    // The automatic styles ahead of the body: number style name => the
    // digits it always shows (pg_sheet_ods_zero_digits()), cell style name
    // => its number style.
    $zero_formats = array();
    $cell_formats = array();
    $previous = libxml_use_internal_errors(true);
    $tables = 0;
    $found = false;
    $made = 0;
    $last_row = 0;
    $last_column = 0;
    // XMLReader::next() moves past an element's subtree to what follows
    // it; the walk then takes that node as it is, without reading on.
    $skip = false;

    while ($skip ? $reader->next() : $reader->read()) {
        $skip = false;

        if (($reader->nodeType === XMLReader::ELEMENT) && !$found) {
            if (($reader->namespaceURI === $number_ns) && ($reader->localName === 'number-style')) {
                $digits = pg_sheet_ods_zero_digits($reader);

                if ($digits > 0) {
                    $zero_formats[(string) $reader->getAttributeNs('name', $style_ns)] = $digits;
                }

                $skip = !$reader->isEmptyElement;
                continue;
            }

            if (($reader->namespaceURI === $style_ns) && ($reader->localName === 'style') && ($reader->getAttributeNs('family', $style_ns) === 'table-cell')) {
                $cell_formats[(string) $reader->getAttributeNs('name', $style_ns)] = (string) $reader->getAttributeNs('data-style-name', $style_ns);
            }
        }

        if (($reader->nodeType !== XMLReader::ELEMENT) || ($reader->localName !== 'table') || ($reader->namespaceURI !== $table_ns)) {
            continue;
        }

        if ($tables++ !== $sheet) {
            // Another sheet: passed over without reading its cells.
            $skip = true;
            continue;
        }

        $found = true;

        if ($reader->isEmptyElement) {
            break;
        }

        $table_depth = $reader->depth;
        $row_number = 1;
        // A cell style name => the digits its number style shows, 0 for
        // none; the columns whose default cell style shows some, as
        // [first, last, digits].
        $zero_of = function ($name) use ($zero_formats, $cell_formats) {
            $name = (string) $name;

            return (isset($cell_formats[$name]) && isset($zero_formats[$cell_formats[$name]])) ? $zero_formats[$cell_formats[$name]] : 0;
        };
        $zero_columns = array();
        $next_column = 0;

        while (($skip ? $reader->next() : $reader->read()) && ($reader->depth > $table_depth)) {
            $skip = false;

            if ($reader->nodeType !== XMLReader::ELEMENT) {
                continue;
            }

            // A column's default cell style stands for its cells that have
            // none of their own or of their row.
            if (($reader->namespaceURI === $table_ns) && ($reader->localName === 'table-column')) {
                $columns_repeated = pg_sheet_ods_repeat($reader->getAttributeNs('number-columns-repeated', $table_ns));
                $digits = $zero_of($reader->getAttributeNs('default-cell-style-name', $table_ns));

                if ($digits > 0) {
                    $zero_columns[] = array($next_column, $next_column + $columns_repeated - 1, $digits);
                }

                $next_column += $columns_repeated;
                $skip = !$reader->isEmptyElement;
                continue;
            }

            // Rows stand in the table or in its row groups, columns in its
            // column groups; shapes and named ranges hold no cell.
            if (($reader->namespaceURI !== $table_ns) || ($reader->localName !== 'table-row')) {
                if (($reader->namespaceURI === $table_ns) && in_array($reader->localName, array('table-row-group', 'table-header-rows', 'table-rows', 'table-column-group', 'table-header-columns', 'table-columns'), true)) {
                    continue;
                }

                $skip = !$reader->isEmptyElement;
                continue;
            }

            $rows_repeated = pg_sheet_ods_repeat($reader->getAttributeNs('number-rows-repeated', $table_ns));
            $row_style = $reader->getAttributeNs('default-cell-style-name', $table_ns);
            $row = array();
            $column = 0;

            if (!$reader->isEmptyElement) {
                $row_depth = $reader->depth;

                $skip_cell = false;

                while (($skip_cell ? $reader->next() : $reader->read()) && ($reader->depth > $row_depth)) {
                    $skip_cell = false;

                    if (($reader->nodeType !== XMLReader::ELEMENT) || ($reader->depth !== $row_depth + 1)) {
                        continue;
                    }

                    if (($reader->namespaceURI !== $table_ns) || !in_array($reader->localName, array('table-cell', 'covered-table-cell'), true)) {
                        $skip_cell = !$reader->isEmptyElement;
                        continue;
                    }

                    $columns_repeated = pg_sheet_ods_repeat($reader->getAttributeNs('number-columns-repeated', $table_ns));
                    // Only a plain number is padded: a percentage or an
                    // amount shows its own format.
                    $plain = ($reader->getAttributeNs('value-type', 'urn:oasis:names:tc:opendocument:xmlns:office:1.0') === 'float');
                    $cell_style = $reader->getAttributeNs('style-name', $table_ns);
                    $cell = pg_sheet_ods_cell($reader);

                    if ($cell !== null) {
                        $made += $columns_repeated * $rows_repeated;
                        $last_row = max($last_row, $row_number + $rows_repeated - 1);
                        $last_column = max($last_column, $column + $columns_repeated);

                        if (($made > PG_SHEET_ODS_MAX_CELLS) || ($last_row * $last_column > PG_SHEET_ODS_MAX_RANGE)) {
                            $error = 'large';
                            break 3;
                        }

                        while (count($row) < $column) {
                            $row[] = null;
                        }

                        $own = (($cell_style !== null) && ($cell_style !== '')) ? $cell_style : $row_style;

                        for ($index = 0; $index < $columns_repeated; $index++) {
                            $digits = !$plain ? 0 : ((($own !== null) && ($own !== '')) ? $zero_of($own) : pg_sheet_ods_zero_column($zero_columns, $column + $index));
                            $row[] = ($digits > 0) ? pg_sheet_zero_pad($cell, $digits) : $cell;
                        }
                    }

                    // An empty run is stepped over at once, whatever its
                    // length.
                    $column += $columns_repeated;
                }
            }

            if (!empty($row)) {
                for ($index = 0; $index < $rows_repeated; $index++) {
                    yield $row_number + $index => $row;
                }
            }

            $row_number += $rows_repeated;
        }

        break;
    }

    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    $reader->close();

    if ($error !== '') {
        return;
    }

    if (pg_zip_entry_overran() || ($tables === 0)) {
        $error = 'read';
    } elseif (!$found) {
        $error = 'sheet';
    }
}

/**
 * The digits an .ods number style always shows when it is a whole number
 * with leading zeros (number:min-integer-digits of 2 or more, no decimals,
 * no grouping), with or without fixed text; 0 for any other style, and for
 * one with a condition (style:map). Read from the reader on its
 * number:number-style element, which is left where it is.
 *
 * @param XMLReader $reader
 * @return int
 */
function pg_sheet_ods_zero_digits($reader)
{
    if ($reader->isEmptyElement || !class_exists('DOMDocument')) {
        return 0;
    }

    $style = $reader->expand();

    if (!$style) {
        return 0;
    }

    $number_ns = 'urn:oasis:names:tc:opendocument:xmlns:datastyle:1.0';
    $style_ns = 'urn:oasis:names:tc:opendocument:xmlns:style:1.0';
    $digits = 0;
    $numbers = 0;

    foreach ($style->childNodes as $child) {
        if ($child->nodeType !== XML_ELEMENT_NODE) {
            continue;
        }

        if (($child->namespaceURI === $number_ns) && ($child->localName === 'text')) {
            continue;
        }

        if (($child->namespaceURI === $style_ns) && ($child->localName === 'text-properties')) {
            continue;
        }

        if (($child->namespaceURI !== $number_ns) || ($child->localName !== 'number') || $child->hasChildNodes()) {
            return 0;
        }

        $numbers++;
        $decimals = $child->getAttributeNS($number_ns, 'decimal-places');
        $min_decimals = $child->getAttributeNS($number_ns, 'min-decimal-places');

        if ((($decimals !== '') && ($decimals !== '0')) || (($min_decimals !== '') && ($min_decimals !== '0')) || ($child->getAttributeNS($number_ns, 'grouping') === 'true')) {
            return 0;
        }

        $digits = (int) $child->getAttributeNS($number_ns, 'min-integer-digits');
    }

    return (($numbers === 1) && ($digits >= 2)) ? min($digits, 255) : 0;
}

/**
 * The digits a column's default cell style shows for a column (0-based),
 * 0 when it shows none.
 *
 * @param array $ranges [first, last, digits] of pg_sheet_ods_rows()
 * @param int   $column
 * @return int
 */
function pg_sheet_ods_zero_column($ranges, $column)
{
    foreach ($ranges as $range) {
        if (($column >= $range[0]) && ($column <= $range[1])) {
            return $range[2];
        }
    }

    return 0;
}

/**
 * A repeat count of an .ods row or cell: 1 when it is not given; a count
 * below 1 is read as 1.
 *
 * @param string|null $attribute
 * @return int
 */
function pg_sheet_ods_repeat($attribute)
{
    if (($attribute === null) || ($attribute === '')) {
        return 1;
    }

    return max(1, min(1073741824, (int) $attribute));
}

/**
 * One .ods cell, typed (pg_sheet_rows()), or null when it holds nothing, read
 * node by node from the reader on its element and left on its last node.
 *
 * The value comes from the cell's office attributes (a number's
 * office:value, a date's office:date-value, a boolean's
 * office:boolean-value), the text from its paragraphs, joined by a line
 * break, with text:s, text:tab and text:line-break written out and a
 * comment (office:annotation) left out. A time alone is a fraction of a
 * day.
 *
 * @param XMLReader $reader on a table:table-cell element
 * @return array|null
 */
function pg_sheet_ods_cell($reader)
{
    $office_ns = 'urn:oasis:names:tc:opendocument:xmlns:office:1.0';
    $text_ns = 'urn:oasis:names:tc:opendocument:xmlns:text:1.0';
    $type = (string) $reader->getAttributeNs('value-type', $office_ns);
    $value = $reader->getAttributeNs('value', $office_ns);
    $date = $reader->getAttributeNs('date-value', $office_ns);
    $time = $reader->getAttributeNs('time-value', $office_ns);
    $boolean = $reader->getAttributeNs('boolean-value', $office_ns);
    $string = $reader->getAttributeNs('string-value', $office_ns);
    $currency_code = $reader->getAttributeNs('currency', $office_ns);
    // LibreOffice marks a formula's error result in its own namespace; the
    // cell is otherwise a string showing #DIV/0!.
    $error = ($reader->getAttributeNs('value-type', 'urn:org:documentfoundation:names:experimental:calc:xmlns:calcext:1.0') === 'error');
    $paragraphs = array();

    if (!$reader->isEmptyElement) {
        $depth = $reader->depth;
        $skip_below = -1;
        $kinds = array(XMLReader::TEXT, XMLReader::CDATA, XMLReader::WHITESPACE, XMLReader::SIGNIFICANT_WHITESPACE);

        while ($reader->read() && ($reader->depth > $depth)) {
            // Inside a comment, or a paragraph's own sub-elements of no text.
            if (($skip_below >= 0) && ($reader->depth > $skip_below)) {
                continue;
            }

            $skip_below = -1;
            $level = $reader->depth - $depth;

            if ($reader->nodeType === XMLReader::ELEMENT) {
                if ($level === 1) {
                    if (($reader->namespaceURI === $text_ns) && ($reader->localName === 'p')) {
                        $paragraphs[] = '';
                    } elseif (!$reader->isEmptyElement) {
                        // A comment, a shape or anything else that is not
                        // the cell's own text.
                        $skip_below = $reader->depth;
                    }

                    continue;
                }

                if (empty($paragraphs) || ($reader->namespaceURI !== $text_ns)) {
                    continue;
                }

                $last = count($paragraphs) - 1;

                if ($reader->localName === 's') {
                    $count = $reader->getAttributeNs('c', $text_ns);
                    $paragraphs[$last] .= str_repeat(' ', (($count === null) || ($count === '')) ? 1 : max(1, min(1000, (int) $count)));
                } elseif ($reader->localName === 'tab') {
                    $paragraphs[$last] .= "\t";
                } elseif ($reader->localName === 'line-break') {
                    $paragraphs[$last] .= "\n";
                } elseif (in_array($reader->localName, array('note', 'ruby-text'), true) && !$reader->isEmptyElement) {
                    // A footnote's body and a ruby's reading are not the
                    // cell's text.
                    $skip_below = $reader->depth;
                }

                continue;
            }

            if (($level >= 2) && !empty($paragraphs) && in_array($reader->nodeType, $kinds, true)) {
                $paragraphs[count($paragraphs) - 1] .= $reader->value;
            }
        }
    }

    $text = implode("\n", $paragraphs);

    switch ($type) {
        case 'float':
        case 'percentage':
        case 'currency':
            if (($value !== null) && is_numeric(trim($value))) {
                $currency = ($type === 'currency') ? trim((string) $currency_code) : '';

                return array('t' => 'n', 'v' => pg_sheet_number_text(trim($value))) + (($currency !== '') ? array('currency' => $currency) : array());
            }
            break;

        case 'date':
            $serial = pg_sheet_iso_serial((string) $date);

            if ($serial !== null) {
                return array('t' => 'd', 'v' => $serial);
            }
            break;

        case 'time':
            $serial = pg_sheet_ods_time_serial((string) $time);

            if ($serial !== null) {
                return array('t' => 'd', 'v' => $serial) + (((float) $serial >= 1) ? array('elapsed' => true) : array());
            }
            break;

        case 'boolean':
            if (($boolean !== null) && ($boolean !== '')) {
                return array('t' => 'b', 'v' => in_array(strtolower(trim($boolean)), array('true', '1'), true) ? '1' : '0');
            }
            break;

        case 'string':
            if (empty($paragraphs) && ($string !== null)) {
                return array('t' => 's', 'v' => $string);
            }

            return empty($paragraphs) ? null : array('t' => $error ? 'e' : 's', 'v' => $text);

        default:
            // No value type: an empty cell, whatever it shows.
            return null;
    }

    // A value type without its value: the text it shows.
    return empty($paragraphs) ? null : array('t' => 's', 'v' => $text);
}

/**
 * An .ods duration (office:time-value, PT12H30M00S) as a fraction of a day,
 * or null when it is not one.
 *
 * @param string $text
 * @return string|null
 */
function pg_sheet_ods_time_serial($text)
{
    if (!preg_match('/^(-)?P(?:(\d+)D)?(?:T(?:(\d+)H)?(?:(\d+)M)?(?:(\d+(?:\.\d+)?)S)?)?$/', trim((string) $text), $match) || (trim((string) $text) === 'P')) {
        return null;
    }

    $seconds = (isset($match[2]) ? (float) $match[2] * 86400 : 0.0)
        + (isset($match[3]) ? (float) $match[3] * 3600 : 0.0)
        + (isset($match[4]) ? (float) $match[4] * 60 : 0.0)
        + (isset($match[5]) ? (float) $match[5] : 0.0);

    return pg_sheet_float_text((($match[1] === '-') ? -1 : 1) * $seconds / 86400);
}

/* ---------------------------------------------------------------------------
   .xls
   --------------------------------------------------------------------------- */

/**
 * The rows of an .xls sheet (pg_sheet_rows()).
 *
 * excel_reader2.php reads the file, through Pg_Sheet_Xls_Reader
 * (includes/sheet_read_xls.php), which reads only the sheet asked for,
 * refuses a damaged stream before the library walks it, and gives each cell
 * its exact type: a number as the importers always took it ((string) of
 * the float), a date by its cell's number format, a boolean, an error, text
 * decoded from the workbook's code page. The library holds the sheet whole: a BIFF8 sheet
 * stops at 65,536 rows and 256 columns.
 *
 * @param string $path
 * @param int    $sheet
 * @param string $error
 * @param array  $hidden see pg_sheet_rows()
 * @return Generator
 */
function pg_sheet_xls_rows($path, $sheet, &$error, &$hidden = null)
{
    $reader = pg_sheet_xls_load($path, $sheet);

    if (!is_object($reader)) {
        $error = ($reader === 'sheet') ? 'sheet' : 'read';
        return;
    }

    $hidden = $reader->pg_hidden;

    yield from $reader->pg_each_row();
}

/**
 * One .xls sheet read, its cells held compactly by the reader
 * (Pg_Sheet_Xls_Reader::pg_each_row() gives the rows), or 'read' when the
 * file could not be read, 'sheet' when it has no such sheet.
 *
 * @param string $path
 * @param int    $sheet
 * @return Pg_Sheet_Xls_Reader|string
 */
function pg_sheet_xls_load($path, $sheet)
{
    if (!is_file($path)) {
        return 'read';
    }

    // PHP 7 reports the library's PHP 4 constructors as deprecated while it
    // compiles the file; a reported notice there stopped the load halfway,
    // before its constants. The reader never calls those constructors.
    @require_once(PG_FUNCTIONS_DIR . '/excel_reader2.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/sheet_read_xls.php');

    $reader = new Pg_Sheet_Xls_Reader((int) $sheet);

    try {
        // The library reads a damaged file with warnings at every turn; the
        // reader's own checks decide whether what it read is taken.
        @$reader->read($path);
    } catch (Throwable $exception) {
        return 'read';
    }

    $error = $reader->pg_error();
    $reader->pg_release();

    return ($error === '') ? $reader : $error;
}

/**
 * The worksheets of an .xls file in the order pg_sheet_rows() counts them:
 * name and whether it is hidden; or 'read' when the file could not be read.
 * No sheet's cells are read.
 *
 * @param string $path
 * @return array|string
 */
function pg_sheet_xls_sheets($path)
{
    if (!is_file($path)) {
        return 'read';
    }

    @require_once(PG_FUNCTIONS_DIR . '/excel_reader2.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/sheet_read_xls.php');

    // A sheet past any the file can hold: every worksheet is walked past.
    $reader = new Pg_Sheet_Xls_Reader(PHP_INT_MAX);

    try {
        @$reader->read($path);
    } catch (Throwable $exception) {
        return 'read';
    }

    return $reader->pg_sheet_list();
}

/**
 * Whether a file's first bytes are HTML: a page or a bare table, after a
 * byte order mark, white space and comments. Excel 2003 XML (a Workbook
 * element) and text are not.
 *
 * @param string $head the file's first bytes
 * @return bool
 */
function pg_sheet_head_is_html($head)
{
    $head = (string) $head;

    if (strncmp($head, "\xEF\xBB\xBF", 3) === 0) {
        $head = substr($head, 3);
    } elseif ((strncmp($head, "\xFF\xFE", 2) === 0) || (strncmp($head, "\xFE\xFF", 2) === 0)) {
        // UTF-16: the markup is ASCII, one byte of each pair.
        $head = str_replace("\0", '', substr($head, 2));
    }

    $head = strtolower(ltrim($head));

    while (strncmp($head, '<!--', 4) === 0) {
        $end = strpos($head, '-->');

        if ($end === false) {
            return false;
        }

        $head = ltrim(substr($head, $end + 3));
    }

    if (strncmp($head, '<?xml', 5) === 0) {
        return (strpos($head, '<html') !== false) && (strpos($head, '<workbook') === false);
    }

    return (bool) preg_match('~^<(?:!doctype\s+html|html|head|body|meta|title|style|table)[\s>/]~', $head);
}

/**
 * The rows of an HTML table, as pg_sheet_rows() gives them: every tr that
 * holds no other row, in document order (a row holding a table gives way
 * to the table's rows); its td and th cells as text (type s), a colspan
 * followed by empty cells. Dates and amounts stay the bank's text, which the
 * importer reads as it reads a CSV's.
 *
 * The file is parsed as data by PHP's DOM, nothing it names fetched
 * (LIBXML_NONET), and only its text is taken. It is held to the preview's
 * DOM ceiling (PG_OFFICE_MAX_DOM) and its cells to the .ods ceilings
 * (PG_SHEET_ODS_MAX_CELLS, PG_SHEET_ODS_MAX_RANGE); past them $error is
 * large. Its charset is the byte order mark's, then UTF-8 when 8-bit bytes
 * are valid UTF-8, then the meta tag's, else the site language's page
 * (pg_sheet_html_charset()).
 *
 * @param string $path
 * @param int    $sheet only 0: a page is one sheet
 * @param string $error '' or read, large, sheet
 * @return Generator
 */
function pg_sheet_html_rows($path, $sheet, &$error)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/office.php');

    $error = '';

    if ((int) $sheet !== 0) {
        $error = 'sheet';
        return;
    }

    $size = is_file($path) ? @filesize($path) : false;

    if (($size === false) || !class_exists('DOMDocument') || !class_exists('DOMXPath')) {
        $error = 'read';
        return;
    }

    if ($size > PG_OFFICE_MAX_DOM) {
        $error = 'large';
        return;
    }

    $bytes = (string) @file_get_contents($path);
    $dom = pg_sheet_html_document($bytes);

    if ($dom === null) {
        $error = 'read';
        return;
    }

    $rows = array();
    $made = 0;
    $width = 0;
    $xpath = new DOMXPath($dom);

    foreach ($xpath->query('//tr[not(.//tr)]') as $tr) {
        $cells = array();

        foreach ($tr->childNodes as $node) {
            if (!($node instanceof DOMElement) || (($node->nodeName !== 'td') && ($node->nodeName !== 'th'))) {
                continue;
            }

            $span = min(PG_SHEET_HTML_MAX_COLSPAN, max(1, (int) $node->getAttribute('colspan')));
            $cells[] = array('t' => 's', 'v' => pg_sheet_html_cell_text($node));

            for ($i = 1; $i < $span; $i++) {
                $cells[] = array('t' => 's', 'v' => '');
            }

            $made += $span;
        }

        if (empty($cells)) {
            continue;
        }

        $rows[] = $cells;
        $width = max($width, count($cells));

        // The importers square every row to the widest.
        if (($made > PG_SHEET_ODS_MAX_CELLS) || (count($rows) * $width > PG_SHEET_ODS_MAX_RANGE)) {
            $error = 'large';
            return;
        }
    }

    unset($xpath, $dom);

    if (empty($rows)) {
        $error = 'read';
        return;
    }

    foreach ($rows as $index => $cells) {
        yield $index + 1 => $cells;
    }
}

/**
 * An HTML file's bytes as a DOM, or null. The text is turned into UTF-8 by
 * its charset (pg_sheet_html_charset()), every character past ASCII written
 * as a character reference and the meta tags' charset taken out, so libxml
 * reads the same characters whatever it guesses the encoding to be.
 *
 * @param string $bytes
 * @return DOMDocument|null
 */
function pg_sheet_html_document($bytes)
{
    list($charset, $mark) = pg_sheet_html_charset($bytes);
    $text = pg_mail_charset_to_utf8(substr((string) $bytes, $mark), $charset);

    if (function_exists('mb_encode_numericentity')) {
        $text = mb_encode_numericentity($text, array(0x80, 0x10FFFF, 0, 0x1FFFFF), 'UTF-8');
    } else {
        $text = preg_replace_callback('~[\x{80}-\x{10FFFF}]~u', function ($match) {
            return '&#' . pg_sheet_utf8_code_point($match[0]) . ';';
        }, $text);
    }

    if (!is_string($text) || ($text === '')) {
        return null;
    }

    $text = preg_replace('~(<meta\b[^>]*?)\bcharset\s*=~i', '$1data-charset=', $text);

    if (!is_string($text)) {
        return null;
    }

    $dom = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $loaded = $dom->loadHTML($text, LIBXML_NONET | LIBXML_COMPACT | LIBXML_NOERROR | LIBXML_NOWARNING);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    return $loaded ? $dom : null;
}

/**
 * An HTML file's charset and the length of its byte order mark, in the
 * incoming mail's order: the mark's (UTF-8, UTF-16) first; then UTF-8 when
 * the file holds an 8-bit byte and is wholly valid UTF-8; then a meta tag's
 * in the first 8 KB (charset= in either form; UTF-16/UTF-32 without a mark
 * read as UTF-8); else '' (pg_mail_charset_to_utf8() then keeps valid UTF-8
 * and reads anything else in the site language's page). Only a 7-bit file follows its
 * meta whatever it says: Windows-1254 Turkish is in practice never valid
 * UTF-8, while a file converted to UTF-8 often keeps its template's old meta.
 *
 * @param string $bytes
 * @return array charset, mark length
 */
function pg_sheet_html_charset($bytes)
{
    $bytes = (string) $bytes;

    if (strncmp($bytes, "\xEF\xBB\xBF", 3) === 0) {
        return array('utf-8', 3);
    }

    if (strncmp($bytes, "\xFF\xFE", 2) === 0) {
        return array('utf-16le', 2);
    }

    if (strncmp($bytes, "\xFE\xFF", 2) === 0) {
        return array('utf-16be', 2);
    }

    if (preg_match('~[\x80-\xFF]~', $bytes) && pg_mail_is_utf8($bytes)) {
        return array('utf-8', 0);
    }

    if (preg_match('~<meta\b[^>]*?\bcharset\s*=\s*["\']?\s*([a-z0-9_.:-]{1,40})~i', substr($bytes, 0, 8192), $match)) {
        $charset = strtolower($match[1]);

        // The meta was read as ASCII, so the bytes are not UTF-16 or UTF-32
        // (a browser reads such a meta as UTF-8 too, WHATWG Encoding).
        if (preg_match('~^(?:utf-?(?:16|32)|ucs-?[24]|unicode)~', $charset)) {
            return array('utf-8', 0);
        }

        return array($charset, 0);
    }

    return array('', 0);
}

/**
 * A cell's text as a browser shows it: script, style and template left out,
 * a line break or a block between words read as a space, every run of white
 * space (a no-break space too) one space, the ends trimmed.
 *
 * @param DOMNode $node
 * @return string
 */
function pg_sheet_html_cell_text($node)
{
    $text = '';

    foreach ($node->childNodes as $child) {
        if ($child instanceof DOMText) {
            $text .= $child->nodeValue;
        } elseif ($child instanceof DOMElement) {
            $name = $child->nodeName;

            if (in_array($name, array('script', 'style', 'template'), true)) {
                continue;
            }

            $block = in_array($name, array('br', 'p', 'div', 'li', 'tr', 'table'), true);
            $text .= ($block ? ' ' : '') . pg_sheet_html_cell_text($child) . ($block ? ' ' : '');
        }
    }

    $text = str_replace("\xC2\xA0", ' ', $text);

    return trim((string) preg_replace('~[ \t\r\n\f\x0B]+~', ' ', $text));
}

/**
 * The code point of one UTF-8 character.
 *
 * @param string $char
 * @return int
 */
function pg_sheet_utf8_code_point($char)
{
    $bytes = array_values((array) unpack('C*', (string) $char));
    $count = count($bytes);

    if ($count === 2) {
        return (($bytes[0] & 0x1F) << 6) | ($bytes[1] & 0x3F);
    }

    if ($count === 3) {
        return (($bytes[0] & 0x0F) << 12) | (($bytes[1] & 0x3F) << 6) | ($bytes[2] & 0x3F);
    }

    if ($count === 4) {
        return (($bytes[0] & 0x07) << 18) | (($bytes[1] & 0x3F) << 12) | (($bytes[2] & 0x3F) << 6) | ($bytes[3] & 0x3F);
    }

    return $count ? $bytes[0] : 0xFFFD;
}
