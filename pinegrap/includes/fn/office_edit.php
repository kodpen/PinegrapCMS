<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Cell values of an Excel workbook changed on the server, in the file itself.
 *
 * The preview (includes/fn/office.php) draws a workbook as tables; this
 * writes the values a person changed in those tables back into the package
 * without rebuilding it. Only the rows that carry a change are rewritten,
 * and every other part of the zip (styles, column widths, charts, pictures,
 * macros, the shared strings) is copied across untouched. A changed text goes
 * in as an inline string, so the shared string table and the cells that
 * point into it are never renumbered.
 *
 * Formulas are not worked out here. The results they cached may depend on
 * what changed, so those results are taken out of every sheet and the
 * workbook is marked to calculate on opening: Excel honours the mark, and
 * LibreOffice, which trusts a cached result whatever the mark says, works out
 * every formula that has none. The preview shows such a cell as one waiting
 * to be calculated.
 *
 * What is never changed here, and what the preview is told so it can say
 * why: formulas, values linked by the spreadsheet program (pictures in a
 * cell, data types), cells hidden under a merge, the header and totals rows
 * of a table, pivot tables, array formulas, the locked cells of a protected
 * sheet, and sheets whose cells carry no address. A package that is
 * digitally signed is not changed at all.
 *
 * One save takes an ordered list of changes of every kind: cells, the format
 * of ranges, rows and columns inserted or deleted, sheets added, renamed,
 * deleted or moved, column widths, row heights and a frozen top row
 * (includes/fn/office_format.php, office_shift.php, office_sheets.php,
 * office_size.php). Each is applied to the workbook as the one before it
 * left it, all on one copy; a refusal writes nothing.
 *
 * The file is replaced in one step at the end: the new package is built and
 * checked beside it, and only a package that reads back is put in its place.
 * The version the person opened (a hash of the bytes) must still be the one
 * on disk, so an edit made meanwhile is never overwritten.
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
 * The most cells one save may change.
 */
define('PG_OFFICE_EDIT_MAX_CHANGES', 5000);

/**
 * The most steps one save may take: each format range, row or column, and
 * sheet change, and each run of cells between them, rebuilds the package
 * once.
 */
define('PG_OFFICE_EDIT_MAX_STEPS', 100);

/**
 * The longest text a spreadsheet cell holds (Excel's own limit).
 */
define('PG_OFFICE_EDIT_MAX_TEXT', 32767);

/**
 * The largest sheet part rewritten in memory, in bytes unpacked. A sheet is
 * read whole into a string to be patched; past this size it is shown but
 * not offered for editing.
 */
define('PG_OFFICE_EDIT_MAX_PART', 32 * 1024 * 1024);

/**
 * The longest formula text handed to the preview for a cell's tooltip, and
 * how much formula text one sheet hands out in all, in bytes; past that the
 * cells are still locked, with the plain reason.
 */
define('PG_OFFICE_EDIT_FORMULA_LABEL', 255);
define('PG_OFFICE_EDIT_FORMULA_TEXT', 1000000);

/**
 * The most merged areas and array formula ranges a sheet may hold, together,
 * and the most tables and pivot tables, to be offered for editing. Each one
 * is looked at for every cell, here and in the preview; a sheet with more is
 * shown but not changed.
 */
define('PG_OFFICE_EDIT_MAX_RANGES', 10000);
define('PG_OFFICE_EDIT_MAX_TABLES', 1000);

/* ---------------------------------------------------------------------------
   Addresses
   --------------------------------------------------------------------------- */

/**
 * A column number as its letters: 0 is A, 25 is Z, 26 is AA.
 *
 * @param int $index
 * @return string
 */
function pg_office_xlsx_column_name($index)
{
    $name = '';
    $index = (int) $index + 1;

    while ($index > 0) {
        $rest = ($index - 1) % 26;
        $name = chr(65 + $rest) . $name;
        $index = (int) (($index - 1) / 26);
    }

    return $name;
}

/**
 * A cell address as its row and column: "B7" is [7, 1]. The dollar signs of
 * an absolute address are allowed; anything outside a sheet's grid (16384
 * columns, 1048576 rows) is not an address.
 *
 * @param string $reference
 * @return array|null [row, column]
 */
function pg_office_xlsx_cell($reference)
{
    if (!preg_match('/^\$?([A-Z]{1,3})\$?([1-9][0-9]{0,6})$/', (string) $reference, $match)) {
        return null;
    }

    $column = 0;

    for ($index = 0; $index < strlen($match[1]); $index++) {
        $column = ($column * 26) + (ord($match[1][$index]) - 64);
    }

    $row = (int) $match[2];

    if (($column > 16384) || ($row > 1048576)) {
        return null;
    }

    return array($row, $column - 1);
}

/**
 * A range ("A1:C3", or a single cell) as its corners, top left first:
 * [first row, first column, last row, last column].
 *
 * @param string $reference
 * @return array|null
 */
function pg_office_xlsx_range($reference)
{
    $parts = explode(':', trim((string) $reference));

    if (count($parts) > 2) {
        return null;
    }

    $from = pg_office_xlsx_cell($parts[0]);
    $to = (count($parts) === 2) ? pg_office_xlsx_cell($parts[1]) : $from;

    if (($from === null) || ($to === null)) {
        return null;
    }

    return array(min($from[0], $to[0]), min($from[1], $to[1]), max($from[0], $to[0]), max($from[1], $to[1]));
}

/**
 * Whether a cell lies inside a range.
 *
 * @param int   $row
 * @param int   $column
 * @param array $range pg_office_xlsx_range()
 * @return bool
 */
function pg_office_xlsx_in_range($row, $column, $range)
{
    return ($row >= $range[0]) && ($row <= $range[2]) && ($column >= $range[1]) && ($column <= $range[3]);
}

/* ---------------------------------------------------------------------------
   Values
   --------------------------------------------------------------------------- */

/**
 * The text a person typed, made fit for a cell: line breaks as the
 * spreadsheet stores them, and the characters XML cannot carry taken out.
 *
 * @param string $text
 * @return string|null null when it is not UTF-8 text
 */
function pg_office_xlsx_clean_text($text)
{
    if (!is_string($text) || !mb_check_encoding($text, 'UTF-8')) {
        return null;
    }

    $text = str_replace(array("\r\n", "\r"), "\n", $text);

    return (string) preg_replace('/[^\x{9}\x{A}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text);
}

/**
 * A typed number as the sheet stores it, or null when the text is not one.
 * The text is read with the panel's decimal mark (pg_number_separators()),
 * as the grid draws numbers: where the mark is a comma (Turkish) a lone
 * comma or point is the decimal mark and grouping marks are not read, so
 * "1.234,5" stays text; where the mark is a point a comma only groups
 * thousands, so "1,234.5" is 1234.5 and "20,5" stays text rather than
 * becoming a number a thousand times off. Text with a leading zero ("007",
 * a phone number) and numbers longer than a spreadsheet keeps exactly
 * (15 digits) stay text too, as they would lose what makes them what they
 * are.
 *
 * @param string      $text
 * @param string|null $decimal the decimal mark typed with; null for the panel's
 * @return string|null
 */
function pg_office_xlsx_parse_number($text, $decimal = null)
{
    $text = trim((string) $text);

    if ($decimal === null) {
        $decimal = pg_office_typed_decimal_mark();
    }

    if ($decimal === ',') {
        $pattern = '/^([+-]?)(\d*)(?:[.,](\d+))?(?:[eE]([+-]?\d{1,3}))?$/';
    } else {
        $pattern = '/^([+-]?)(\d{1,3}(?:,\d{3})+|\d*)(?:\.(\d+))?(?:[eE]([+-]?\d{1,3}))?$/';
    }

    if (!preg_match($pattern, $text, $match)) {
        return null;
    }

    $sign = ($match[1] === '-') ? '-' : '';
    $whole = str_replace(',', '', $match[2]);
    $fraction = isset($match[3]) ? $match[3] : '';
    $exponent = isset($match[4]) ? $match[4] : '';

    if (($whole === '') && ($fraction === '')) {
        return null;
    }

    if ((strlen($whole) > 1) && ($whole[0] === '0')) {
        return null;
    }

    $fraction = rtrim($fraction, '0');

    if (strlen(ltrim($whole . $fraction, '0')) > 15) {
        return null;
    }

    $number = (($whole === '') ? '0' : $whole) . (($fraction !== '') ? '.' . $fraction : '');

    if ($exponent !== '') {
        $value = (float) ($number . 'E' . $exponent);

        if (is_infinite($value) || is_nan($value)) {
            return null;
        }

        $number .= 'E' . $exponent;
    }

    if (($number === '0') || (preg_match('/^0(\.0*)?(E[+-]?\d+)?$/', $number))) {
        return '0';
    }

    return $sign . $number;
}

/**
 * A typed percent ("20%", "12,5 %") as the number the sheet stores (0.2,
 * 0.125), or null when the text is not one, read with the decimal mark
 * pg_office_xlsx_parse_number() takes. The point is moved in the digits,
 * so the number is exact.
 *
 * @param string $text
 * @param string|null $decimal ',' or '.'; null reads the panel's
 * @return string|null
 */
function pg_office_xlsx_parse_percent($text, $decimal = null)
{
    $text = trim((string) $text);

    if (substr($text, -1) !== '%') {
        return null;
    }

    $number = pg_office_xlsx_parse_number(rtrim(substr($text, 0, -1)), $decimal);

    if (($number === null) || ($number === '0')) {
        return $number;
    }

    if (preg_match('/^(.*)E([+-]?\d+)$/', $number, $parts)) {
        return $parts[1] . 'E' . ((int) $parts[2] - 2);
    }

    $sign = ($number[0] === '-') ? '-' : '';
    $pieces = explode('.', ltrim($number, '-'));
    $fraction = isset($pieces[1]) ? $pieces[1] : '';
    $scale = strlen($fraction) + 2;
    $digits = ltrim($pieces[0] . $fraction, '0');

    if (strlen($digits) > $scale) {
        $whole = substr($digits, 0, -$scale);
        $fraction = substr($digits, -$scale);
    } else {
        $whole = '0';
        $fraction = str_repeat('0', $scale - strlen($digits)) . $digits;
    }

    $fraction = rtrim($fraction, '0');

    return $sign . $whole . (($fraction !== '') ? '.' . $fraction : '');
}

/**
 * The decimal mark a typed number is read with: the panel's
 * (pg_number_separators()), a point when that is not loaded. A mark given
 * (',' or '.') is used from then on in this request, '' goes back to the
 * panel's: the unit tests read Turkish and English input in one run.
 *
 * @param string|null $set
 * @return string ',' or '.'
 */
function pg_office_typed_decimal_mark($set = null)
{
    static $mark = null;

    if ($set !== null) {
        $mark = in_array($set, array(',', '.'), true) ? $set : null;
    }

    if ($mark !== null) {
        return $mark;
    }

    if (!function_exists('pg_number_separators')) {
        return '.';
    }

    $separators = pg_number_separators();

    return ($separators['decimal'] === ',') ? ',' : '.';
}

/**
 * A typed date or time as the day count the sheet stores, or null. The
 * forms read are the one the preview shows (2026-10-19, with an optional
 * time), the Turkish one (19.10.2026, or 19.10.26) and a time alone (08:45, 8:45:30,
 * 25:30 for a duration), which is a fraction of a day. Day 0 is 30 December
 * 1899, or 1 January 1904 in a workbook that counts from there, and is read
 * (the preview shows a time cell as day 0 with its time). The 1900 count
 * of spreadsheets holds a 29 February that never was, so 1 January to
 * 28 February 1900 are its days 1 to 59, one less than a count from day 0;
 * 31 December 1899 has no number.
 *
 * @param string $text
 * @param bool   $date1904
 * @return string|null
 */
function pg_office_xlsx_parse_date($text, $date1904)
{
    $text = trim((string) $text);

    if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})(?:[ T](\d{1,2}):(\d{2})(?::(\d{2}))?)?$/', $text, $match)) {
        $year = (int) $match[1];
        $month = (int) $match[2];
        $day = (int) $match[3];
    } elseif (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4}|\d{2})(?: (\d{1,2}):(\d{2})(?::(\d{2}))?)?$/', $text, $match)) {
        // A year of two digits as a spreadsheet reads it: 00 to 29 in this
        // century, 30 to 99 in the last.
        $year = (int) $match[3];
        $year += (strlen($match[3]) === 2) ? (($year < 30) ? 2000 : 1900) : 0;
        $month = (int) $match[2];
        $day = (int) $match[1];
    } elseif (preg_match('/^(\d{1,4}):(\d{2})(?::(\d{2}))?$/', $text, $match)) {
        // A time alone, as a time or duration cell shows it: a fraction of
        // a day, and over 24 hours (an [h] format) whole days with it.
        $minute = (int) $match[2];
        $second = isset($match[3]) ? (int) $match[3] : 0;

        if (($minute > 59) || ($second > 59)) {
            return null;
        }

        return pg_office_xlsx_day_fraction(0, ((int) $match[1] * 3600) + ($minute * 60) + $second);
    } else {
        return null;
    }

    $hour = isset($match[4]) ? (int) $match[4] : 0;
    $minute = isset($match[5]) ? (int) $match[5] : 0;
    $second = isset($match[6]) ? (int) $match[6] : 0;

    if (!checkdate($month, $day, $year) || ($hour > 23) || ($minute > 59) || ($second > 59)) {
        return null;
    }

    $days = (int) floor(gmmktime(0, 0, 0, $month, $day, $year) / 86400) + ($date1904 ? 24107 : 25569);

    // Day 0 (30 December 1899, or 1 January 1904) is how the preview shows
    // a time cell; the day after it has no number in the 1900 count.
    if (($days < 0) || (!$date1904 && ($days === 1))) {
        return null;
    }

    // Spreadsheets' days before 1 March 1900 are one less than this count.
    if (!$date1904 && ($days > 1) && ($days < 61)) {
        $days--;
    }

    return pg_office_xlsx_day_fraction($days, ($hour * 3600) + ($minute * 60) + $second);
}

/**
 * A day count with seconds into the day, as a cell stores it: whole when
 * there are no seconds, else with up to ten decimals and no trailing zeros.
 *
 * @param int $days
 * @param int $seconds
 * @return string
 */
function pg_office_xlsx_day_fraction($days, $seconds)
{
    if ($seconds === 0) {
        return (string) $days;
    }

    return rtrim(rtrim(sprintf('%.10F', $days + ($seconds / 86400)), '0'), '.');
}

/**
 * A typed yes or no, as the sheet stores a boolean ('1' or '0'), or null.
 *
 * @param string $text
 * @return string|null
 */
function pg_office_xlsx_parse_bool($text)
{
    $text = mb_strtoupper(trim((string) $text), 'UTF-8');

    if (in_array($text, array('TRUE', 'DOĞRU', '1'), true)) {
        return '1';
    }

    if (in_array($text, array('FALSE', 'YANLIŞ', '0'), true)) {
        return '0';
    }

    return null;
}

/**
 * What a typed text becomes in a cell. A cell keeps the kind it has when the
 * text fits it: a text cell stays text, a yes/no cell stays one for
 * TRUE/FALSE. A cell formatted as a number, money or percent takes a number
 * when the text reads as one, whatever it held before, a percent ("20%")
 * as its hundredth, as a spreadsheet takes it; one formatted as a
 * date or a time takes a date or a time (pg_office_xlsx_parse_date()), and
 * a text cell there keeps text that is not one. An empty cell, or one
 * holding a number, takes a number when the text is one. A cell formatted
 * as text (@) always takes text. A leading "=" is kept as text here: a
 * simple formula is read before (pg_office_xlsx_typed_formula()).
 *
 * @param string $text     the cleaned text (pg_office_xlsx_clean_text())
 * @param string $was      the cell's kind now: empty, number, string, bool, error
 * @param string $format   the cell's number format kind: number (number, money, percent), date, text or ''
 * @param bool   $date1904
 * @return array kind (empty, number, string, bool), value
 */
function pg_office_xlsx_typed($text, $was, $format, $date1904)
{
    if ($text === '') {
        return array('kind' => 'empty', 'value' => '');
    }

    if (($format === 'text') || (($was === 'string') && !in_array($format, array('number', 'date'), true))) {
        return array('kind' => 'string', 'value' => $text);
    }

    if ($was === 'bool') {
        $bool = pg_office_xlsx_parse_bool($text);

        if ($bool !== null) {
            return array('kind' => 'bool', 'value' => $bool);
        }
    }

    if ($format === 'date') {
        $serial = pg_office_xlsx_parse_date($text, $date1904);

        if ($serial !== null) {
            return array('kind' => 'number', 'value' => $serial);
        }

        if ($was === 'string') {
            return array('kind' => 'string', 'value' => $text);
        }
    }

    $number = pg_office_xlsx_parse_number($text);

    if (($number === null) && ($format === 'number')) {
        $number = pg_office_xlsx_parse_percent($text);
    }

    if ($number !== null) {
        return array('kind' => 'number', 'value' => $number);
    }

    return array('kind' => 'string', 'value' => $text);
}

/**
 * The formula a typed text becomes, as Excel stores it (English names,
 * commas, no leading "="), or null when the text is not one: it must start
 * with "=" and be a simple formula (pg_office_formula_parse()), typed with
 * the English function names or those of the panel's language, its figures
 * the way the site writes them (pg_office_formula_typed(): "=B2*1,5" where
 * the decimal is a comma). A cell formatted as text (@) takes the text as it
 * is, as in Excel.
 *
 * @param string $text     the cleaned text
 * @param string $format   the cell's number format kind: date, text or ''
 * @param string $language the panel's language code
 * @return string|null
 */
function pg_office_xlsx_typed_formula($text, $format, $language)
{
    $text = (string) $text;

    if (($format === 'text') || (substr($text, 0, 1) !== '=') || !function_exists('pg_office_formula_parse')) {
        return null;
    }

    $tree = pg_office_formula_parse(pg_office_formula_typed($text, pg_office_typed_decimal_mark() === ','), (string) $language);

    return ($tree === null) ? null : pg_office_formula_text($tree);
}

/**
 * A stored formula's tree when the formula is a simple one this code works
 * out and lets a person change, else null: a formula of its own cell (not
 * shared, not an array or a data table, no range of cells it fills) whose
 * text pg_office_formula_parse() reads with the English names. A cell whose
 * value is linked to more than its text (vm) never is.
 *
 * @param string $text   the formula's text
 * @param string $kind   its t attribute ('' or normal for a plain one)
 * @param bool   $spread it carries ref or si (shared, array, data table)
 * @param bool   $linked the cell carries vm
 * @return array|null
 */
function pg_office_xlsx_simple_formula($text, $kind, $spread, $linked)
{
    if ($spread || $linked || !in_array((string) $kind, array('', 'normal'), true) || !function_exists('pg_office_formula_parse')) {
        return null;
    }

    return pg_office_formula_parse((string) $text, 'en');
}

/**
 * The simple formula of a cell in a parsed row (pg_office_xlsx_simple_formula()),
 * or null.
 *
 * @param DOMElement $cell
 * @return array|null
 */
function pg_office_xlsx_cell_formula($cell)
{
    $formula = pg_office_xlsx_child($cell, 'f');

    if ($formula === null) {
        return null;
    }

    $spread = $formula->hasAttribute('ref') || $formula->hasAttribute('si');

    return pg_office_xlsx_simple_formula($formula->textContent, $formula->getAttribute('t'), $spread, (string) $cell->getAttribute('vm') !== '');
}

/* ---------------------------------------------------------------------------
   The workbook around the sheets
   --------------------------------------------------------------------------- */

/**
 * Does the workbook count its days from 1904 (old Mac files)?
 *
 * @param string $workbook_xml xl/workbook.xml
 * @return bool
 */
function pg_office_xlsx_date1904($workbook_xml)
{
    return (bool) preg_match('/<(?:[A-Za-z_][\w.\-]*:)?workbookPr\b[^>]*\sdate1904\s*=\s*["\'](?:1|true)["\']/', (string) $workbook_xml);
}

/**
 * Does the workbook ask for a password before it is changed? Excel's
 * "password to modify" is a fileSharing element with the password's hash
 * (hashValue, or reservationPassword in older files); read-only recommended
 * alone is advice and no password. A workbook so reserved is not changed
 * here, as a document with writeProtection is not
 * (pg_office_docx_restriction()).
 *
 * The attributes before the password are skipped one quoted value at a
 * time: XML allows a raw > inside a value (userName="R&amp;D >Team"), and a
 * name inside another attribute's value is not an attribute. A start tag
 * too long for PCRE to walk token by token (thousands of attributes; the
 * match stops with a stack or backtrack limit error) counts as reserved, so
 * an error never opens a workbook for editing.
 *
 * @param string $workbook_xml xl/workbook.xml
 * @return bool
 */
function pg_office_xlsx_write_reserved($workbook_xml)
{
    return 0 !== preg_match('/<(?:[A-Za-z_][\w.\-]*:)?fileSharing\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*?\s(?:reservationPassword|hashValue)\s*=\s*["\'][^"\']/', (string) $workbook_xml);
}

/**
 * Does a number format show its numbers as text? A format has up to four
 * sections split by ";" (positive, negative, zero, text); only the first
 * decides what a typed number becomes. "@" there (the Text format, or
 * "No: "@) makes the cell text. An "@" in a later section only says how
 * text values look: the accounting formats (_-* #,##0.00 ₺_-;…;_-@_-) and
 * Excel's locale dates (d/m/yy;@) are number and date formats. A ";" or an
 * "@" inside quotes, inside brackets ([$-409]), escaped with "\" or taken by
 * a padding (_x) or fill (*x) is a character, not a section or a
 * placeholder.
 *
 * @param string $code a numFmt formatCode
 * @return bool
 */
function pg_office_xlsx_text_format($code)
{
    $code = (string) $code;
    $length = strlen($code);
    $index = 0;

    while ($index < $length) {
        $character = $code[$index];

        if ($character === ';') {
            return false;
        }

        if ($character === '@') {
            return true;
        }

        if ($character === '"') {
            $close = strpos($code, '"', $index + 1);
            $index = ($close === false) ? $length : $close + 1;
        } elseif ($character === '[') {
            $close = strpos($code, ']', $index + 1);
            $index = ($close === false) ? $length : $close + 1;
        } elseif (in_array($character, array('\\', '_', '*'), true)) {
            $index += 2;
        } else {
            $index++;
        }
    }

    return false;
}

/**
 * The cell styles that matter to an edit, by style number: those whose
 * number format shows a date, those whose numbers show as text
 * (pg_office_xlsx_text_format()), those that show a number, money or a
 * percent (pg_office_xlsx_style_looks()), and those not locked by a
 * sheet's protection.
 *
 * @param ZipArchive $zip
 * @param string     $refused set to large or damaged when the style part could not be read whole; a save does not
 *                            guess the kinds then
 * @return array date, text, number, open: style number => true
 */
function pg_office_xlsx_style_kinds($zip, &$refused = null)
{
    $out = array('date' => pg_office_xlsx_date_styles($zip, $refused), 'text' => array(), 'number' => array(), 'open' => array());
    $styles = pg_office_xml($zip, pg_sheet_xlsx_part($zip, 'styles', 'xl/styles.xml'), $status);
    pg_office_refuse($refused, $status);

    if ($styles === null) {
        return $out;
    }

    if (function_exists('pg_office_xlsx_style_looks')) {
        foreach (pg_office_xlsx_style_looks($styles) as $index => $look) {
            if (isset($look['n']) && in_array($look['n'], array('number', 'money', 'percent'), true)) {
                $out['number'][(int) $index] = true;
            }
        }
    }

    $text_formats = array(49 => true);

    foreach ($styles->getElementsByTagNameNS('*', 'numFmt') as $format) {
        if (pg_office_xlsx_text_format(pg_office_attr($format, 'formatCode'))) {
            $text_formats[(int) pg_office_attr($format, 'numFmtId')] = true;
        }
    }

    foreach ($styles->getElementsByTagNameNS('*', 'cellXfs') as $xfs) {
        $index = 0;

        foreach ($xfs->childNodes as $xf) {
            if (($xf->nodeType !== XML_ELEMENT_NODE) || ($xf->localName !== 'xf')) {
                continue;
            }

            if (isset($text_formats[(int) pg_office_attr($xf, 'numFmtId')])) {
                $out['text'][$index] = true;
            }

            foreach ($xf->childNodes as $child) {
                if (($child->nodeType === XML_ELEMENT_NODE) && ($child->localName === 'protection')
                    && in_array(strtolower(pg_office_attr($child, 'locked')), array('0', 'false'), true)) {
                    $out['open'][$index] = true;
                }
            }

            $index++;
        }

        break;
    }

    return $out;
}

/**
 * The number format kind of a cell style as pg_office_xlsx_typed() reads
 * it: text, date, number (number, money, percent) or ''.
 *
 * @param array $styles pg_office_xlsx_style_kinds()
 * @param int   $style
 * @return string
 */
function pg_office_xlsx_style_format($styles, $style)
{
    foreach (array('text', 'date', 'number') as $kind) {
        if (isset($styles[$kind][(int) $style])) {
            return $kind;
        }
    }

    return '';
}

/**
 * Marks the workbook to calculate every formula when it is next opened: the
 * values the formulas cached were worked out from cells that may have
 * changed, and a spreadsheet program that trusts them would show the old
 * totals. The calculation settings element gains the flag, or is added in
 * its place in the workbook's element order when there is none.
 *
 * The part is small, so it is changed with DOM; only its direct children are
 * looked at (a workbook view may carry an extension list of its own). One
 * past PG_OFFICE_MAX_DOM is not built as a tree.
 *
 * @param string $xml xl/workbook.xml
 * @return string|null null when it is not a workbook, or too large
 */
function pg_office_xlsx_patch_workbook($xml)
{
    if (strlen((string) $xml) > PG_OFFICE_MAX_DOM) {
        return null;
    }

    $document = new DOMDocument('1.0', 'UTF-8');
    $previous = libxml_use_internal_errors(true);
    $loaded = $document->loadXML((string) $xml, LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    if (!$loaded || ($document->documentElement->localName !== 'workbook')) {
        return null;
    }

    $root = $document->documentElement;
    $calculation = pg_office_xlsx_child($root, 'calcPr');

    if ($calculation === null) {
        // Named with the root's own prefix and no namespace of its own: the
        // part is written out as text, where the prefix (or the default
        // namespace) the root declares is what gives it its meaning.
        $calculation = $document->createElement((($root->prefix !== '') ? $root->prefix . ':' : '') . 'calcPr');

        // The elements that follow calcPr in a workbook, in the schema's
        // order; the new one goes before the first of them the file has.
        $after = array('oleSize', 'customWorkbookViews', 'pivotCaches', 'smartTagPr', 'smartTagTypes', 'webPublishing',
            'fileRecoveryPr', 'webPublishObjects', 'extLst');
        $next = null;

        foreach ($root->childNodes as $child) {
            if (($child->nodeType === XML_ELEMENT_NODE) && in_array($child->localName, $after, true)) {
                $next = $child;
                break;
            }
        }

        if ($next !== null) {
            $root->insertBefore($calculation, $next);
        } else {
            $root->appendChild($calculation);
        }
    }

    $calculation->setAttribute('fullCalcOnLoad', '1');

    if ((string) $document->encoding === '') {
        $document->encoding = 'UTF-8';
    }

    return $document->saveXML();
}

/* ---------------------------------------------------------------------------
   What may not be changed
   --------------------------------------------------------------------------- */

/**
 * Walks one sheet for what decides which of its cells may be changed: the
 * formulas, the linked values, the merges, the array formulas, whether the
 * sheet is protected, and whether every row and cell carries its address
 * (a writer may leave them out; such a sheet is shown but not edited).
 *
 * Cells are listed one by one only when asked, and only up to a row: the
 * preview needs them for the part of the sheet it shows, a save only needs
 * the sheet-wide facts (it looks at the cells it changes itself).
 *
 * A cell the file does not hold takes the row's own style (customFormat)
 * when there is one, else its column's, else the default style
 * (pg_office_xlsx_new_cell_style()): so that the preview can tell which
 * empty cells of a protected sheet are open, the rows with a style of their
 * own, the columns whose style is unlocked (and, when the default style is
 * unlocked, the columns whose style is not) and the cells in the file that
 * keep a locked style although that rule would open them are listed too.
 * The column styles are the save's own (pg_office_xlsx_column_styles()), so
 * that both read the same <cols> lists the same way.
 *
 * @param XMLReader $reader        opened on the sheet
 * @param int       $until_row     list the cells of rows up to this one; 0 for none
 * @param array     $open_styles   style number => true for unlocked styles
 * @param array     $column_styles pg_office_xlsx_column_styles() of the same sheet
 * @return array addressed, unusual, crowded (more ranges than are kept), protected, merges, arrays, locked (ref => formula|value),
 *               formulas (ref => text), open (ref => true), closed (ref => true), rows (row => open?), columns ([first, last] 0-based),
 *               closed_columns ([first, last] 0-based; only when the default style is unlocked)
 */
function pg_office_xlsx_scan($reader, $until_row, $open_styles, $column_styles = array())
{
    $out = array(
        'addressed' => true,
        'unusual' => false,
        'crowded' => false,
        'protected' => false,
        'merges' => array(),
        'arrays' => array(),
        'locked' => array(),
        'formulas' => array(),
        'open' => array(),
        'closed' => array(),
        'rows' => array(),
        'columns' => pg_office_xlsx_column_ranges($column_styles, $open_styles, true),
        'closed_columns' => array(),
    );

    // Whether a new cell with no row style of its own would be open, by
    // column: its column's style, else the default style (number 0).
    $default_open = isset($open_styles[0]);
    $open_columns = array();

    foreach ($column_styles as $column => $style) {
        $open_columns[$column] = isset($open_styles[(int) $style]);
    }

    if ($default_open) {
        $out['closed_columns'] = pg_office_xlsx_column_ranges($column_styles, $open_styles, false);
    }

    $row = 0;
    $row_open = null;
    $cell = '';
    $linked = false;
    $record = false;
    $ranges = 0;
    $formula_text = 0;
    $previous = libxml_use_internal_errors(true);
    libxml_clear_errors();

    while (@$reader->read()) {
        $type = $reader->nodeType;

        if (in_array($type, array(XMLReader::COMMENT, XMLReader::CDATA, XMLReader::DOC_TYPE, XMLReader::PI), true)) {
            // The row splice reads the sheet as text and does not know
            // these (a comment or an instruction may hold "<row" of its
            // own); a sheet that has them is shown, not changed.
            $out['unusual'] = true;
            continue;
        }

        if ($type === XMLReader::END_ELEMENT) {
            if ($reader->localName === 'c') {
                $cell = '';
            }
            continue;
        }

        if ($type !== XMLReader::ELEMENT) {
            continue;
        }

        switch ($reader->localName) {
            case 'row':
                $number = (string) $reader->getAttribute('r');

                if (!ctype_digit($number)) {
                    $out['addressed'] = false;
                }

                $row = (int) $number;
                $cell = '';
                $row_open = null;

                if (in_array(strtolower((string) $reader->getAttribute('customFormat')), array('1', 'true'), true) && ((string) $reader->getAttribute('s') !== '')) {
                    $row_open = isset($open_styles[(int) $reader->getAttribute('s')]);

                    if (($until_row > 0) && ($row <= $until_row)) {
                        $out['rows'][$row] = $row_open;
                    }
                }
                break;

            case 'c':
                $reference = (string) $reader->getAttribute('r');
                $position = pg_office_xlsx_cell($reference);

                if (($position === null) || ($position[0] !== $row)) {
                    $out['addressed'] = false;
                    $cell = '';
                    break;
                }

                $record = ($until_row > 0) && ($row <= $until_row) && ($position[1] < PG_OFFICE_MAX_COLUMNS);
                $cell = $reader->isEmptyElement ? '' : $reference;
                $linked = ((string) $reader->getAttribute('vm') !== '');

                if ($record) {
                    if (((string) $reader->getAttribute('vm') !== '') || ((string) $reader->getAttribute('t') === 'd')) {
                        $out['locked'][$reference] = 'value';
                    } elseif (isset($open_styles[(int) $reader->getAttribute('s')])) {
                        $out['open'][$reference] = true;
                    } elseif (($row_open === null) ? (isset($open_columns[$position[1]]) ? $open_columns[$position[1]] : $default_open) : $row_open) {
                        $out['closed'][$reference] = true;
                    }
                }
                break;

            case 'f':
                if ($cell === '') {
                    break;
                }

                // A What-If data table is written like an array formula: its
                // formula on the top left result cell, the rest of its ref
                // range only cached values (Excel shows them as {=TABLE()}
                // and refuses a change to part of one), so it locks the same.
                if (in_array((string) $reader->getAttribute('t'), array('array', 'dataTable'), true)) {
                    $range = pg_office_xlsx_range((string) $reader->getAttribute('ref'));

                    if (($range !== null) && (++$ranges <= PG_OFFICE_EDIT_MAX_RANGES)) {
                        $out['arrays'][] = $range;
                    }
                }

                if ($record) {
                    $kind = (string) $reader->getAttribute('t');
                    $spread = ($reader->getAttribute('ref') !== null) || ($reader->getAttribute('si') !== null);

                    // Read node by node, and no more than the longest simple
                    // formula (four bytes a character at most); the label
                    // keeps its own length.
                    $over = false;
                    $formula = ($reader->isEmptyElement || ($formula_text >= PG_OFFICE_EDIT_FORMULA_TEXT)) ? '' : pg_office_reader_text($reader, PG_OFFICE_FORMULA_MAX_LENGTH * 4, $over);

                    // A simple formula is worked out again by the save and
                    // may be changed like a value; any other stays locked.
                    $simple = !$over && ($formula !== '') && (pg_office_xlsx_simple_formula($formula, $kind, $spread, $linked) !== null);

                    // A locked formula's text is only the cell's label; an
                    // open one goes whole, as the grid works it out and opens
                    // it in the cell's editor, where a cut text would read as
                    // another formula.
                    if ($formula !== '') {
                        $out['formulas'][$cell] = $simple ? $formula : mb_substr($formula, 0, PG_OFFICE_EDIT_FORMULA_LABEL, 'UTF-8');
                        $formula_text += strlen($out['formulas'][$cell]);
                    }

                    if (!$simple) {
                        $out['locked'][$cell] = 'formula';
                        unset($out['open'][$cell], $out['closed'][$cell]);
                    }
                }
                break;

            case 'mergeCell':
                $range = pg_office_xlsx_range((string) $reader->getAttribute('ref'));

                if (($range !== null) && (++$ranges <= PG_OFFICE_EDIT_MAX_RANGES)) {
                    $out['merges'][] = $range;
                }
                break;

            case 'sheetProtection':
                $out['protected'] = in_array(strtolower((string) $reader->getAttribute('sheet')), array('1', 'true'), true);
                break;
        }
    }

    // A sheet that stops being XML part of the way through was not read to
    // its end, so its merges and its protection are not known.
    if (count(libxml_get_errors()) > 0) {
        $out['unusual'] = true;
    }

    $out['crowded'] = ($ranges > PG_OFFICE_EDIT_MAX_RANGES);

    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    return $out;
}

/**
 * The areas of a sheet that belong to something the spreadsheet program
 * keeps in step with the cells: the header and totals rows of each table
 * (their text is also the column's name inside the table part, and a
 * mismatch is reported as a damaged file) and each pivot table.
 *
 * @param ZipArchive $zip
 * @param string     $sheet_part
 * @param string     $refused    set to large or damaged when the sheet's relationships or one of its table parts
 *                               could not be read whole
 * @return array[]|null [first row, first column, last row, last column, table|pivot]; null when the
 *                      sheet has more tables than are read (PG_OFFICE_EDIT_MAX_TABLES), or when $refused
 */
function pg_office_xlsx_bound_ranges($zip, $sheet_part, &$refused = null)
{
    $out = array();
    $folder = substr($sheet_part, 0, (int) strrpos($sheet_part, '/') + 1);
    $rels = pg_office_rels($zip, $folder . '_rels/' . substr($sheet_part, strlen($folder)) . '.rels', $refused);
    $tables = 0;

    if ($refused !== '') {
        return null;
    }

    foreach ($rels as $relationship) {
        if ($relationship['external'] || !in_array($relationship['type'], array('table', 'pivottable'), true)) {
            continue;
        }

        if (++$tables > PG_OFFICE_EDIT_MAX_TABLES) {
            return null;
        }

        $part = pg_office_xml($zip, pg_office_part_name($folder, $relationship['target']), $status);
        pg_office_refuse($refused, $status);

        // A table whose area cannot be read leaves no cell of the sheet
        // open to a change.
        if ($refused !== '') {
            return null;
        }

        if ($part === null) {
            continue;
        }

        if ($relationship['type'] === 'table') {
            $range = pg_office_xlsx_range(pg_office_attr($part->documentElement, 'ref'));

            if ($range === null) {
                continue;
            }

            $header = pg_office_attr($part->documentElement, 'headerRowCount');
            $header = ($header === '') ? 1 : (int) $header;
            $totals = (int) pg_office_attr($part->documentElement, 'totalsRowCount');

            if ($header > 0) {
                $out[] = array($range[0], $range[1], min($range[2], $range[0] + $header - 1), $range[3], 'table');
            }

            if ($totals > 0) {
                $out[] = array(max($range[0], $range[2] - $totals + 1), $range[1], $range[2], $range[3], 'table');
            }

            continue;
        }

        foreach ($part->getElementsByTagNameNS('*', 'location') as $location) {
            $range = pg_office_xlsx_range(pg_office_attr($location, 'ref'));

            if ($range !== null) {
                $out[] = array($range[0], $range[1], $range[2], $range[3], 'pivot');
            }

            break;
        }
    }

    return $out;
}

/**
 * Why a cell may not be changed, from the sheet-wide facts: '' when it may.
 * The cell's own content (a formula, a linked value) is looked at by the
 * caller, which has the cell in hand.
 *
 * @param int   $row
 * @param int   $column
 * @param array $scan   pg_office_xlsx_scan()
 * @param array $bound  pg_office_xlsx_bound_ranges()
 * @return string merged, array, table, pivot or ''
 */
function pg_office_xlsx_range_lock($row, $column, $scan, $bound)
{
    // The top left cell of a merge is the one that shows; the rest are kept
    // under it and only come back when the merge is undone.
    foreach ($scan['merges'] as $range) {
        if (pg_office_xlsx_in_range($row, $column, $range) && (($row !== $range[0]) || ($column !== $range[1]))) {
            return 'merged';
        }
    }

    foreach ($scan['arrays'] as $range) {
        if (pg_office_xlsx_in_range($row, $column, $range)) {
            return 'array';
        }
    }

    foreach ($bound as $range) {
        if (pg_office_xlsx_in_range($row, $column, $range)) {
            return $range[4];
        }
    }

    return '';
}

/**
 * Is the package digitally signed? Changing any part of it would break the
 * signature, so such a file is not changed here.
 *
 * @param ZipArchive $zip
 * @return bool
 */
function pg_office_signed($zip)
{
    for ($index = 0; $index < $zip->numFiles; $index++) {
        if (strpos((string) $zip->getNameIndex($index), '_xmlsignatures/') === 0) {
            return true;
        }
    }

    return false;
}

/**
 * What the preview needs to offer a sheet's cells for editing: whether the
 * sheet may be changed at all (and why not), and which of its shown cells
 * may not, with the reason.
 *
 * @param ZipArchive $zip       open on the package
 * @param array      $sheet     pg_office_xlsx_sheets() entry
 * @param int        $until_row the last row number the preview shows
 * @param array      $styles    pg_office_xlsx_style_kinds()
 * @return array ok, why, protected, locked, formulas, open, closed, rows, columns, closed_columns,
 *               other (a new cell with no row or column style is open), ranges
 */
function pg_office_xlsx_sheet_edit_info($zip, $sheet, $until_row, $styles)
{
    $out = array('ok' => false, 'why' => '', 'protected' => false, 'locked' => array(), 'formulas' => array(), 'open' => array(), 'closed' => array(), 'rows' => array(), 'columns' => array(), 'closed_columns' => array(), 'other' => false, 'ranges' => array());

    if ($sheet['type'] !== 'worksheet') {
        $out['why'] = 'kind';
        return $out;
    }

    $stat = $zip->statName($sheet['part']);

    if (($stat === false) || ((int) $stat['size'] > PG_OFFICE_EDIT_MAX_PART)) {
        $out['why'] = 'large';
        return $out;
    }

    // Read whole, as the save reads it, and only when it unpacks to exactly
    // the size its entry declares (a stream through zip:// would go on).
    $xml = (string) pg_zip_entry_contents($zip, $sheet['part'], PG_OFFICE_EDIT_MAX_PART, $unread);

    if (!pg_office_xlsx_utf8_part(substr($xml, 0, 200))) {
        $out['why'] = 'unusual';
        return $out;
    }

    $reader = new XMLReader();

    if (($xml === '') || !@$reader->XML($xml, null, LIBXML_NONET)) {
        $out['why'] = 'unusual';
        return $out;
    }

    // The column styles as the save reads them (pg_office_xlsx_patch_sheet()).
    $prefix = (preg_match('/<([A-Za-z_][\w.\-]*:)?worksheet(?=[\s>])/', $xml, $root) && isset($root[1])) ? $root[1] : '';
    $scan = pg_office_xlsx_scan($reader, max(0, (int) $until_row), $styles['open'], pg_office_xlsx_column_styles($xml, $prefix));
    $reader->close();
    unset($xml);

    if (!$scan['addressed']) {
        $out['why'] = 'layout';
        return $out;
    }

    if ($scan['unusual']) {
        $out['why'] = 'unusual';
        return $out;
    }

    $bound = pg_office_xlsx_bound_ranges($zip, $sheet['part'], $bound_refused);

    if ($bound_refused === 'damaged') {
        $out['why'] = 'unusual';
        return $out;
    }

    if ($scan['crowded'] || ($bound === null)) {
        $out['why'] = 'large';
        return $out;
    }

    $out['ok'] = true;
    $out['protected'] = $scan['protected'];
    $out['locked'] = $scan['locked'];
    $out['formulas'] = $scan['formulas'];
    // What opens a cell matters only under protection.
    foreach (array('open', 'closed', 'rows', 'columns', 'closed_columns') as $name) {
        $out[$name] = $scan['protected'] ? $scan[$name] : array();
    }

    // A cell the file does not hold, in a row and a column without a style
    // of their own, takes the default style (pg_office_xlsx_new_cell_style()).
    $out['other'] = $scan['protected'] && isset($styles['open'][0]);

    $ranges = array();

    foreach ($scan['merges'] as $range) {
        $ranges[] = array($range[0], $range[1], $range[2], $range[3], 'merged');
    }

    foreach ($scan['arrays'] as $range) {
        $ranges[] = array($range[0], $range[1], $range[2], $range[3], 'array');
    }

    // Only what reaches the rows and columns the preview shows goes to it,
    // cut to them; a save looks at the sheet's own again.
    $last_row = max(0, (int) $until_row);

    foreach (array_merge($ranges, $bound) as $range) {
        if (($range[0] > $last_row) || ($range[1] >= PG_OFFICE_MAX_COLUMNS)) {
            continue;
        }

        $out['ranges'][] = array($range[0], $range[1], min($range[2], $last_row), min($range[3], PG_OFFICE_MAX_COLUMNS - 1), $range[4]);
    }

    return $out;
}

/**
 * Is an XML part declared as UTF-8 (or without a declaration, which means
 * the same)? The row splice works on the text as UTF-8.
 *
 * @param string $head the first bytes of the part
 * @return bool
 */
function pg_office_xlsx_utf8_part($head)
{
    $head = (string) $head;

    if ((strncmp($head, "\xFE\xFF", 2) === 0) || (strncmp($head, "\xFF\xFE", 2) === 0)) {
        return false;
    }

    if (preg_match('/^(?:\xEF\xBB\xBF)?<\?xml[^>]*\sencoding\s*=\s*["\']([^"\']+)["\']/', $head, $match)) {
        return in_array(strtolower($match[1]), array('utf-8', 'utf8'), true);
    }

    return true;
}

/* ---------------------------------------------------------------------------
   Rewriting a sheet
   --------------------------------------------------------------------------- */

/**
 * The kind of value a cell holds now, as pg_office_xlsx_typed() reads it.
 *
 * @param DOMElement|null $cell
 * @return string empty, number, string, bool, error
 */
function pg_office_xlsx_cell_kind($cell)
{
    if ($cell === null) {
        return 'empty';
    }

    $type = (string) $cell->getAttribute('t');

    if (in_array($type, array('s', 'inlineStr', 'str'), true)) {
        return 'string';
    }

    if ($type === 'b') {
        return 'bool';
    }

    if ($type === 'e') {
        return 'error';
    }

    return (pg_office_xlsx_child($cell, 'v') !== null) ? 'number' : 'empty';
}

/**
 * The first child element of a node with this local name.
 *
 * @param DOMNode $node
 * @param string  $local
 * @return DOMElement|null
 */
function pg_office_xlsx_child($node, $local)
{
    foreach ($node->childNodes as $child) {
        if (($child->nodeType === XML_ELEMENT_NODE) && ($child->localName === $local)) {
            return $child;
        }
    }

    return null;
}

/**
 * Puts a new child into a cell or a row in its place in the schema's order:
 * before the trailing extension list when there is one, else last.
 *
 * @param DOMElement $parent
 * @param DOMNode    $child
 */
function pg_office_xlsx_append($parent, $child)
{
    $extension = pg_office_xlsx_child($parent, 'extLst');

    if ($extension !== null) {
        $parent->insertBefore($child, $extension);
    } else {
        $parent->appendChild($child);
    }
}

/**
 * The style a new cell takes: the row's when the row carries one of its own,
 * else its column's, else none (the default style).
 *
 * @param DOMElement $row
 * @param int        $column
 * @param array      $column_styles column number => style number
 * @return string
 */
function pg_office_xlsx_new_cell_style($row, $column, $column_styles)
{
    if (in_array(strtolower((string) $row->getAttribute('customFormat')), array('1', 'true'), true) && ((string) $row->getAttribute('s') !== '')) {
        return (string) (int) $row->getAttribute('s');
    }

    return isset($column_styles[$column]) ? (string) (int) $column_styles[$column] : '';
}

/**
 * The column styles a sheet declares (its <cols> lists), by column number.
 * A sheet may hold more than one list; they are read in order and, where
 * two entries cover the same column, the later one counts. A column whose
 * entry has no style (or style 0) has the default style and is left out.
 *
 * @param string $xml    the sheet
 * @param string $prefix the sheet's own namespace prefix, with its colon
 * @return array column number (0-based) => style number
 */
function pg_office_xlsx_column_styles($xml, $prefix)
{
    $out = array();
    $quoted = preg_quote($prefix, '/');

    if (!preg_match_all('/<' . $quoted . 'cols(?=[\s>])[^>]*>(.*?)<\/' . $quoted . 'cols>/s', $xml, $blocks)) {
        return $out;
    }

    foreach ($blocks[1] as $block) {
        preg_match_all('/<' . $quoted . 'col(?=[\s\/>])([^>]*)>/', $block, $columns);

        foreach ($columns[1] as $attributes) {
            $values = array();

            foreach (array('min', 'max', 'style') as $name) {
                $values[$name] = preg_match('/\s' . $name . '\s*=\s*["\'](\d+)["\']/', $attributes, $found) ? (int) $found[1] : 0;
            }

            if (($values['min'] <= 0) || ($values['max'] < $values['min'])) {
                continue;
            }

            // A run over the rest of the sheet (min 1, max 16384) need not
            // be spelt out cell by cell: only the columns a preview can show
            // ever take a new cell.
            for ($column = $values['min']; $column <= min($values['max'], PG_OFFICE_MAX_COLUMNS); $column++) {
                if ($values['style'] > 0) {
                    $out[$column - 1] = $values['style'];
                } else {
                    unset($out[$column - 1]);
                }
            }
        }
    }

    return $out;
}

/**
 * The columns whose style opens a new cell, or whose style locks it, as
 * runs of next columns.
 *
 * @param array $column_styles pg_office_xlsx_column_styles()
 * @param array $open_styles   style number => true for unlocked styles
 * @param bool  $open          true for the unlocked columns, false for the locked ones
 * @return array[] [first, last] 0-based, in column order
 */
function pg_office_xlsx_column_ranges($column_styles, $open_styles, $open)
{
    $out = array();
    ksort($column_styles);

    foreach ($column_styles as $column => $style) {
        if (isset($open_styles[(int) $style]) !== (bool) $open) {
            continue;
        }

        $last = count($out) - 1;

        if (($last >= 0) && ($out[$last][1] === $column - 1)) {
            $out[$last][1] = $column;
        } else {
            $out[] = array($column, $column);
        }
    }

    return $out;
}

/**
 * Writes the changed values into one row.
 *
 * The row is parsed on its own, inside an element that carries the sheet's
 * namespace declarations so its prefixes resolve, changed with DOM and
 * written back as text. Cells keep their style; a cell that did not exist is
 * made in its column's place with the style a spreadsheet program would
 * give it. A typed simple formula is written as the formula alone. A formula
 * other than a simple one, a linked value or a locked cell of a protected
 * sheet is refused here too, whatever the caller checked before.
 *
 * @param string $row_xml the row as the sheet has it
 * @param int    $number  the row's number
 * @param array  $changes column number => typed text (cleaned)
 * @param array  $context declarations, prefix, styles, date1904, protected, column_styles, language (optional, 'en')
 * @return array ok, xml, error (layout, locked, xml, large), cell, dropped (the cells whose formula went)
 */
function pg_office_xlsx_patch_row($row_xml, $number, $changes, $context)
{
    $fail = function ($error, $cell = '') {
        return array('ok' => false, 'xml' => '', 'error' => $error, 'cell' => $cell);
    };

    // The row is built as a tree to be changed; one past the DOM ceiling
    // (pg_office_xml()) is not.
    if (strlen((string) $row_xml) > PG_OFFICE_MAX_DOM) {
        return $fail('large');
    }

    $prefix = (string) $context['prefix'];
    $document = new DOMDocument('1.0', 'UTF-8');
    $previous = libxml_use_internal_errors(true);
    $loaded = $document->loadXML('<?xml version="1.0" encoding="UTF-8"?><pg-row ' . $context['declarations'] . '>' . $row_xml . '</pg-row>', LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    if (!$loaded) {
        return $fail('xml');
    }

    $row = pg_office_xlsx_child($document->documentElement, 'row');

    if ($row === null) {
        return $fail('xml');
    }

    $cells = array();

    foreach ($row->childNodes as $child) {
        if (($child->nodeType !== XML_ELEMENT_NODE) || ($child->localName !== 'c')) {
            continue;
        }

        $position = pg_office_xlsx_cell($child->getAttribute('r'));

        if (($position === null) || ($position[0] !== (int) $number)) {
            return $fail('layout');
        }

        $cells[$position[1]] = $child;
    }

    $styles = $context['styles'];
    $added = array();
    $dropped = array();
    ksort($changes);

    foreach ($changes as $column => $text) {
        $reference = pg_office_xlsx_column_name($column) . $number;
        $cell = isset($cells[$column]) ? $cells[$column] : null;

        // A simple formula is the one formula a person may change: it is
        // worked out again after the rows are written.
        $had_formula = ($cell !== null) && (pg_office_xlsx_child($cell, 'f') !== null);

        if (($cell !== null) && (($had_formula && (pg_office_xlsx_cell_formula($cell) === null)) || ((string) $cell->getAttribute('vm') !== '') || ((string) $cell->getAttribute('t') === 'd'))) {
            return $fail('locked', $reference);
        }

        $style = ($cell !== null) ? (string) $cell->getAttribute('s') : pg_office_xlsx_new_cell_style($row, $column, $context['column_styles']);
        $style_number = (int) $style;

        if ($context['protected'] && !isset($styles['open'][$style_number])) {
            return $fail('locked', $reference);
        }

        $format = pg_office_xlsx_style_format($styles, $style_number);
        $formula = pg_office_xlsx_typed_formula($text, $format, isset($context['language']) ? $context['language'] : 'en');

        // A formula's cached result says nothing about what a typed value
        // becomes: the cell is taken as empty.
        $typed = ($formula !== null) ? array('kind' => 'formula', 'value' => $formula) : pg_office_xlsx_typed($text, $had_formula ? 'empty' : pg_office_xlsx_cell_kind($cell), $format, $context['date1904']);

        // A formula given a value or emptied leaves the calculation chain.
        if ($had_formula && ($typed['kind'] !== 'formula')) {
            $dropped[] = $reference;
        }

        if ($typed['kind'] === 'empty') {
            if ($cell === null) {
                continue;
            }

            pg_office_xlsx_clear_cell($cell);

            // A cell left with nothing but its address is no cell at all;
            // one with a style keeps it, so its borders and fill stay.
            if (($cell->attributes->length === 1) && (pg_office_xlsx_child($cell, 'extLst') === null)) {
                $row->removeChild($cell);
                unset($cells[$column]);
            }

            continue;
        }

        if ($cell === null) {
            $cell = $document->createElement($prefix . 'c');
            $cell->setAttribute('r', $reference);

            if (($style !== '') && ($style !== '0')) {
                $cell->setAttribute('s', $style);
            }

            // Cells stand in column order; the new one goes before the
            // first that comes after it.
            $next = null;

            foreach ($cells as $other_column => $other) {
                if ($other_column > $column) {
                    $next = $other;
                    break;
                }
            }

            if ($next !== null) {
                $row->insertBefore($cell, $next);
            } else {
                pg_office_xlsx_append($row, $cell);
            }

            $cells[$column] = $cell;
            ksort($cells);
            $added[] = $column;
        }

        pg_office_xlsx_clear_cell($cell);

        // The formula alone: its value is written when the sheet's simple
        // formulas are worked out (pg_office_xlsx_work_formulas()).
        if ($typed['kind'] === 'formula') {
            $formula_node = $document->createElement($prefix . 'f');
            $formula_node->appendChild($document->createTextNode($typed['value']));
            pg_office_xlsx_append($cell, $formula_node);
            continue;
        }

        if ($typed['kind'] === 'string') {
            $cell->setAttribute('t', 'inlineStr');
            $inline = $document->createElement($prefix . 'is');
            $text_node = $document->createElement($prefix . 't');

            // Spaces at either end, and line breaks, are dropped by a
            // reader unless the text says they belong to it.
            if ((trim($typed['value']) !== $typed['value']) || (strpbrk($typed['value'], "\n\t") !== false)) {
                $text_node->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
            }

            $text_node->appendChild($document->createTextNode($typed['value']));
            $inline->appendChild($text_node);
            pg_office_xlsx_append($cell, $inline);
            continue;
        }

        if ($typed['kind'] === 'bool') {
            $cell->setAttribute('t', 'b');
        }

        $value = $document->createElement($prefix . 'v');
        $value->appendChild($document->createTextNode($typed['value']));
        pg_office_xlsx_append($cell, $value);
    }

    // The span a row declares is a hint for the reader's buffers; a cell
    // outside it widens it, and a span list it cannot read is dropped.
    if (!empty($added) && $row->hasAttribute('spans')) {
        if (preg_match('/^(\d+):(\d+)$/', (string) $row->getAttribute('spans'), $span)) {
            $row->setAttribute('spans', min((int) $span[1], min($added) + 1) . ':' . max((int) $span[2], max($added) + 1));
        } else {
            $row->removeAttribute('spans');
        }
    }

    return array('ok' => true, 'xml' => $document->saveXML($row), 'error' => '', 'cell' => '', 'dropped' => $dropped);
}

/**
 * Takes a cell's value away (its formula too: only a simple one reaches
 * here), keeping the cell, its address and its style.
 *
 * @param DOMElement $cell
 */
function pg_office_xlsx_clear_cell($cell)
{
    foreach (array('f', 'v', 'is') as $local) {
        while (($child = pg_office_xlsx_child($cell, $local)) !== null) {
            $cell->removeChild($child);
        }
    }

    $cell->removeAttribute('t');
}

/**
 * Writes the changed values into a sheet, given as text.
 *
 * The rows that carry a change are found in the text and rewritten one by
 * one (pg_office_xlsx_patch_row()); everything between them is copied as it
 * was, byte for byte. Rows stand in number order in a sheet, so one pass
 * from the top finds them all. A row the sheet does not have (one inserted
 * or a sheet added earlier in the same save) is made where its number puts
 * it, with only the cells given a value.
 *
 * @param string $xml     the sheet part
 * @param array  $changes row number => [column number => cleaned text]
 * @param array  $context styles, date1904, protected
 * @return array ok, xml, error (unusual, layout, missing, locked, xml, large), cell, dropped (the cells whose formula went)
 */
function pg_office_xlsx_patch_sheet($xml, $changes, $context)
{
    $fail = function ($error, $cell = '') {
        return array('ok' => false, 'xml' => '', 'error' => $error, 'cell' => $cell);
    };

    $xml = (string) $xml;

    // The splice reads the sheet as text, which is only safe on the markup
    // spreadsheet programs write: no comments, no CDATA, no document type.
    if ((strpos($xml, '<!--') !== false) || (strpos($xml, '<![CDATA[') !== false) || (stripos($xml, '<!DOCTYPE') !== false) || !pg_office_xlsx_utf8_part(substr($xml, 0, 200))) {
        return $fail('unusual');
    }

    if (!preg_match('/<([A-Za-z_][\w.\-]*:)?worksheet(?=[\s>])([^>]*)>/', $xml, $root)) {
        return $fail('unusual');
    }

    $prefix = $root[1];
    $quoted = preg_quote($prefix, '/');
    preg_match_all('/\sxmlns(?::[A-Za-z_][\w.\-]*)?\s*=\s*(?:"[^"]*"|\'[^\']*\')/', $root[2], $declarations);

    $context['prefix'] = $prefix;
    $context['declarations'] = implode('', $declarations[0]);
    $context['column_styles'] = pg_office_xlsx_column_styles($xml, $prefix);

    if (!preg_match('/<' . $quoted . 'sheetData(?=[\s>\/])[^>]*>/', $xml, $data, PREG_OFFSET_CAPTURE)) {
        return $fail('missing');
    }

    // An empty sheet's sheetData closes itself; it is opened so that rows
    // can go in.
    if (substr($data[0][0], -2) === '/>') {
        $open = rtrim(substr($data[0][0], 0, -2)) . '>';
        $xml = substr($xml, 0, $data[0][1]) . $open . '</' . $prefix . 'sheetData>' . substr($xml, $data[0][1] + strlen($data[0][0]));
        $data[0][0] = $open;
    }

    $position = $data[0][1] + strlen($data[0][0]);
    $data_end = strpos($xml, '</' . $prefix . 'sheetData>', $position);

    if ($data_end === false) {
        return $fail('unusual');
    }

    ksort($changes);
    $targets = array_keys($changes);
    $target = 0;
    $out = '';
    $copied = 0;
    $close = '</' . $prefix . 'row>';
    $pattern = '/<' . $quoted . 'row(?=[\s>\/])[^>]*>/';
    $dropped = array();

    // A row the sheet lacks goes in at $at: before the next row, or at the
    // end of sheetData.
    $make = function ($number, $at) use (&$out, &$copied, $xml, $prefix, $changes, $context) {
        $patched = pg_office_xlsx_patch_row('<' . $prefix . 'row r="' . $number . '"></' . $prefix . 'row>', $number, $changes[$number], $context);

        if (!$patched['ok']) {
            return $patched;
        }

        // A row given only empty values is not made.
        if (strpos($patched['xml'], '<' . $prefix . 'c ') !== false) {
            $out .= substr($xml, $copied, $at - $copied) . $patched['xml'];
            $copied = $at;
        }

        return $patched;
    };

    while ($target < count($targets)) {
        if (!preg_match($pattern, $xml, $tag, PREG_OFFSET_CAPTURE, $position) || ($tag[0][1] > $data_end)) {
            $made = $make($targets[$target], $data_end);

            if (!$made['ok']) {
                return $fail($made['error'], $made['cell']);
            }

            $target++;
            continue;
        }

        $start = $tag[0][1];

        if (!preg_match('/\sr\s*=\s*["\'](\d+)["\']/', $tag[0][0], $number)) {
            return $fail('layout');
        }

        if (substr($tag[0][0], -2) === '/>') {
            $finish = $start + strlen($tag[0][0]);
        } else {
            $end = strpos($xml, $close, $start + strlen($tag[0][0]));

            if (($end === false) || ($end > $data_end)) {
                return $fail('unusual');
            }

            $finish = $end + strlen($close);
        }

        $row_number = (int) $number[1];

        if ($row_number > $targets[$target]) {
            $made = $make($targets[$target], $start);

            if (!$made['ok']) {
                return $fail($made['error'], $made['cell']);
            }

            $target++;
            continue;
        }

        if ($row_number === $targets[$target]) {
            $patched = pg_office_xlsx_patch_row(substr($xml, $start, $finish - $start), $row_number, $changes[$row_number], $context);

            if (!$patched['ok']) {
                return $fail($patched['error'], $patched['cell']);
            }

            $out .= substr($xml, $copied, $start - $copied) . $patched['xml'];
            $copied = $finish;
            $dropped = array_merge($dropped, $patched['dropped']);
            $target++;
        }

        $position = $finish;
    }

    return array('ok' => true, 'xml' => pg_office_xlsx_widen_dimension($out . substr($xml, $copied), $changes, $prefix), 'error' => '', 'cell' => '', 'dropped' => $dropped);
}

/**
 * A sheet whose dimension (the range its cells fill) is widened over every
 * cell given a value. Readers that trust it, openpyxl's read-only mode and
 * so pandas among them, leave out a cell outside it. A sheet with no
 * dimension, or one that does not read as a range, is left as it is.
 *
 * @param string $xml
 * @param array  $changes row number => [column number => cleaned text]
 * @param string $prefix  the sheet's namespace prefix, with its colon
 * @return string
 */
function pg_office_xlsx_widen_dimension($xml, $changes, $prefix)
{
    $corners = null;

    foreach ($changes as $row => $columns) {
        foreach ($columns as $column => $text) {
            if ((string) $text === '') {
                continue;
            }

            $corners = ($corners === null)
                ? array($row, $column, $row, $column)
                : array(min($corners[0], $row), min($corners[1], $column), max($corners[2], $row), max($corners[3], $column));
        }
    }

    $pattern = '/(<' . preg_quote($prefix, '/') . 'dimension(?=[\s\/>])[^>]*?\sref\s*=\s*)(["\'])([^"\']*)\2/';

    if (($corners === null) || !preg_match($pattern, $xml, $match, PREG_OFFSET_CAPTURE)) {
        return $xml;
    }

    $range = pg_office_xlsx_range(strtoupper($match[3][0]));

    if ($range === null) {
        return $xml;
    }

    $wide = array(min($range[0], $corners[0]), min($range[1], $corners[1]), max($range[2], $corners[2]), max($range[3], $corners[3]));

    if ($wide === $range) {
        return $xml;
    }

    $ref = pg_office_xlsx_column_name($wide[1]) . $wide[0] . ':' . pg_office_xlsx_column_name($wide[3]) . $wide[2];

    return substr_replace($xml, $match[1][0] . '"' . $ref . '"', $match[0][1], strlen($match[0][0]));
}

/**
 * Takes the cached results out of a sheet's formula cells, leaving the
 * formulas, so that whatever opens the file next works them out from the
 * cells as they are now.
 *
 * Done on the text, cell by cell: a formula and a value never contain a
 * "<" of their own (it is escaped), so a cell's formula and the value after
 * it are matched exactly. The value's type goes with the value. A cell whose
 * value is linked to more than its text (a picture from IMAGE(), a data
 * type: the vm attribute) keeps it. A sheet with markup the match does not
 * read (comments, CDATA) is left as it was.
 *
 * @param string $xml the sheet part
 * @return array ok, xml, count (cells cleared)
 */
function pg_office_xlsx_strip_formula_values($xml)
{
    $xml = (string) $xml;
    $count = 0;

    if ((strpos($xml, '<!--') !== false) || (strpos($xml, '<![CDATA[') !== false) || (stripos($xml, '<!DOCTYPE') !== false)
        || !preg_match('/<([A-Za-z_][\w.\-]*:)?worksheet(?=[\s>])/', $xml, $root)) {
        return array('ok' => false, 'xml' => $xml, 'count' => 0);
    }

    $prefix = isset($root[1]) ? $root[1] : '';
    $quoted = preg_quote($prefix, '/');

    // <c ...>, the formula (empty or with its text), then the value. The
    // attributes never swallow the slash of a tag that closes itself.
    $attributes = '(?:[^>\/]|\/(?!>))*+';
    $pattern = '/<' . $quoted . 'c(?=[\s>])(' . $attributes . ')>(\s*+)'
        . '(<' . $quoted . 'f(?=[\s>\/])' . $attributes . '(?:\/>|>[^<]*+<\/' . $quoted . 'f>))(\s*+)'
        . '<' . $quoted . 'v(?=[\s>\/])' . $attributes . '(?:\/>|>[^<]*+<\/' . $quoted . 'v>)/';

    $out = preg_replace_callback($pattern, function ($match) use ($prefix, &$count) {
        if (preg_match('/\svm\s*=/', $match[1])) {
            return $match[0];
        }

        $count++;

        return '<' . $prefix . 'c' . preg_replace('/\st\s*=\s*(?:"[^"]*"|\'[^\']*\')/', '', $match[1]) . '>' . $match[2] . $match[3] . $match[4];
    }, $xml);

    if (!is_string($out)) {
        return array('ok' => false, 'xml' => $xml, 'count' => 0);
    }

    return array('ok' => true, 'xml' => $out, 'count' => $count);
}

/**
 * The most simple formulas, and the most cells with a value, a sheet may
 * hold for its formulas to be worked out on a save. Past either the sheet's
 * formulas lose their results as other formulas do, and the spreadsheet
 * program works them out on opening.
 */
define('PG_OFFICE_EDIT_MAX_FORMULAS', 5000);
define('PG_OFFICE_EDIT_MAX_FORMULA_CELLS', 200000);

/**
 * Works out a changed sheet's simple formulas again and writes their
 * results; every other formula loses its cached result
 * (pg_office_xlsx_strip_formula_values()).
 *
 * The cells are read once; the simple formulas (pg_office_xlsx_simple_formula())
 * are worked out in dependency order, a formula after the formulas it reads.
 * Formulas reading each other in a circle get #REF!. A simple formula that
 * reads a cell whose value is not known here (another formula's, a shared
 * string past the table read, a strict date) loses its result too. A result
 * is written as Excel writes it: a number, t="str" for a text, t="b" for a
 * logical value, t="e" for an error.
 *
 * @param string   $xml     the sheet part
 * @param callable $strings gives the shared strings (a list), or null when they cannot be read; asked at most once
 * @return array ok, xml, count (cells whose cached result changed), worked (formulas given a result)
 */
function pg_office_xlsx_work_formulas($xml, $strings)
{
    $xml = (string) $xml;
    $plain = function () use ($xml) {
        $stripped = pg_office_xlsx_strip_formula_values($xml);

        return array('ok' => $stripped['ok'], 'xml' => $stripped['xml'], 'count' => $stripped['count'], 'worked' => 0);
    };

    $read = pg_office_xlsx_formula_cells($xml);

    if (($read === null) || empty($read['formulas'])) {
        return $plain();
    }

    // Shared strings are read only when a cell holds one.
    if (!empty($read['shared'])) {
        $list = $strings();

        foreach ($read['shared'] as $row => $columns) {
            foreach ($columns as $column => $index) {
                if (is_array($list) && isset($list[$index])) {
                    $read['values'][$row][$column] = (string) $list[$index];
                } else {
                    $read['unknown'][$row][$column] = true;
                }
            }
        }
    }

    $results = pg_office_xlsx_formula_results($read['formulas'], $read['values'], $read['unknown']);

    $xml_out = pg_office_xlsx_write_formula_results($xml, $results);

    if ($xml_out === null) {
        return $plain();
    }

    $xml_out['worked'] = count(array_filter($results, function ($value) {
        return $value !== null;
    }));

    return $xml_out;
}

/**
 * The cells of a sheet as the formula calculator wants them, read once with
 * a reader: the simple formulas, the values of the other cells, the cells
 * holding a shared string (resolved by the caller) and the cells whose value
 * is not known here.
 *
 * @param string $xml the sheet part
 * @return array|null formulas (ref => [row, column, tree]), values (row => [column => value]),
 *                    shared (row => [column => index]), unknown (row => [column => true]);
 *                    null past the limits or when the sheet is not read to its end
 */
function pg_office_xlsx_formula_cells($xml)
{
    $reader = new XMLReader();

    if (!@$reader->XML($xml, null, LIBXML_NONET)) {
        return null;
    }

    $out = array('formulas' => array(), 'values' => array(), 'shared' => array(), 'unknown' => array());
    $kept = 0;
    $cell = null;
    $previous = libxml_use_internal_errors(true);
    libxml_clear_errors();

    $finish = function ($cell) use (&$out, &$kept) {
        $row = $cell['row'];
        $column = $cell['column'];

        if ($cell['f'] !== null) {
            $tree = pg_office_xlsx_simple_formula($cell['f'], $cell['f_kind'], $cell['f_spread'], $cell['linked']);

            if ($tree === null) {
                $out['unknown'][$row][$column] = true;
            } else {
                $out['formulas'][$cell['ref']] = array($row, $column, $tree);
            }

            return true;
        }

        $value = $cell['v'];

        if ($cell['linked'] || ($cell['t'] === 'd')) {
            $out['unknown'][$row][$column] = true;

            return true;
        }

        switch ($cell['t']) {
            case 's':
                if ($value === '') {
                    return true;
                }

                $out['shared'][$row][$column] = (int) $value;
                break;
            case 'inlineStr':
                $out['values'][$row][$column] = (string) $cell['is'];
                break;
            case 'str':
                $out['values'][$row][$column] = $value;
                break;
            case 'b':
                if ($value === '') {
                    return true;
                }

                $out['values'][$row][$column] = ($value === '1');
                break;
            case 'e':
                if ($value === '') {
                    return true;
                }

                $out['values'][$row][$column] = pg_office_formula_error($value);
                break;
            default:
                if ($value === '') {
                    return true;
                }

                if (is_numeric($value)) {
                    $out['values'][$row][$column] = (float) $value;
                } else {
                    $out['unknown'][$row][$column] = true;
                }
        }

        return (++$kept <= PG_OFFICE_EDIT_MAX_FORMULA_CELLS);
    };

    $ok = true;

    while ($ok && @$reader->read()) {
        $type = $reader->nodeType;

        if (($type === XMLReader::END_ELEMENT) && ($reader->localName === 'c') && ($cell !== null)) {
            $ok = $finish($cell);
            $cell = null;
            continue;
        }

        if ($type !== XMLReader::ELEMENT) {
            continue;
        }

        $name = $reader->localName;

        if ($name === 'c') {
            $position = pg_office_xlsx_cell((string) $reader->getAttribute('r'));

            if ($position === null) {
                $ok = false;
                break;
            }

            $cell = array(
                'ref' => pg_office_xlsx_column_name($position[1]) . $position[0],
                'row' => $position[0],
                'column' => $position[1],
                't' => (string) $reader->getAttribute('t'),
                'linked' => ((string) $reader->getAttribute('vm') !== ''),
                'f' => null, 'f_kind' => '', 'f_spread' => false, 'v' => '', 'is' => '',
            );

            // A cell that closes itself holds nothing.
            if ($reader->isEmptyElement) {
                $cell = null;
            }
            continue;
        }

        if ($cell === null) {
            continue;
        }

        if ($name === 'f') {
            $cell['f_kind'] = (string) $reader->getAttribute('t');
            $cell['f_spread'] = ($reader->getAttribute('ref') !== null) || ($reader->getAttribute('si') !== null);
            $cell['f'] = pg_office_reader_text($reader, PG_OFFICE_FORMULA_MAX_LENGTH * 4 + 1);
        } elseif ($name === 'v') {
            $cell['v'] = pg_office_reader_text($reader, PG_OFFICE_EDIT_MAX_TEXT * 4);
        } elseif ($name === 'is') {
            $cell['is'] = pg_office_reader_text($reader, PG_OFFICE_EDIT_MAX_TEXT * 4);
        }

        if (count($out['formulas']) > PG_OFFICE_EDIT_MAX_FORMULAS) {
            $ok = false;
        }
    }

    $ok = $ok && (count(libxml_get_errors()) === 0);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    $reader->close();

    return $ok ? $out : null;
}

/**
 * The results of a sheet's simple formulas, each worked out after the
 * formulas it reads (pure). Formulas are grouped into strongly connected
 * parts (Tarjan), which come out dependencies first; a part of more than
 * one formula, or a formula reading its own cell, is a circle and gets
 * #REF!. A formula reading an unknown cell, or a formula whose result is
 * unknown, has no result (null).
 *
 * @param array $formulas ref => [row, column, tree]
 * @param array $values   row => [column => value] of the other cells
 * @param array $unknown  row => [column => true]
 * @return array ref => value (float, string, bool, [error => code]) or null
 */
function pg_office_xlsx_formula_results($formulas, $values, $unknown)
{
    // The formula cells by row, to find those inside an area.
    $by_row = array();

    foreach ($formulas as $ref => $formula) {
        $by_row[$formula[0]][$formula[1]] = $ref;
    }

    $state = array(
        'formulas' => $formulas,
        'reads' => array(),
        'blind' => array(),
        'index' => array(),
        'low' => array(),
        'stack' => array(),
        'on_stack' => array(),
        'next' => 0,
        'parts' => array(),
    );

    foreach ($formulas as $ref => $formula) {
        $reads = array();
        $blind = false;

        // Only the rows and columns inside the area are visited when they
        // are fewer than the list's, so a row sum does not walk every
        // formula row of the sheet.
        foreach (pg_office_formula_cells($formula[2]) as $area) {
            foreach (pg_office_formula_area_keys($by_row, $area[0], $area[2]) as $row) {
                foreach (pg_office_formula_area_keys($by_row[$row], $area[1], $area[3]) as $column) {
                    $reads[$by_row[$row][$column]] = true;
                }
            }

            if ($blind) {
                continue;
            }

            foreach (pg_office_formula_area_keys($unknown, $area[0], $area[2]) as $row) {
                if (pg_office_formula_area_keys($unknown[$row], $area[1], $area[3])) {
                    $blind = true;
                    break;
                }
            }
        }

        $state['reads'][$ref] = array_keys($reads);
        $state['blind'][$ref] = $blind;
    }

    foreach ($formulas as $ref => $formula) {
        if (!isset($state['index'][$ref])) {
            pg_office_xlsx_formula_part($ref, $state);
        }
    }

    $results = array();
    $cells = $values;

    foreach ($state['parts'] as $part) {
        $circle = (count($part) > 1) || in_array($part[0], $state['reads'][$part[0]], true);

        foreach ($part as $ref) {
            $value = null;

            if ($circle) {
                $value = pg_office_formula_error('#REF!');
            } elseif (!$state['blind'][$ref]) {
                $known = true;

                foreach ($state['reads'][$ref] as $other) {
                    if (!isset($results[$other])) {
                        $known = false;
                        break;
                    }
                }

                if ($known) {
                    $value = pg_office_formula_value($formulas[$ref][2], $cells);
                }
            }

            $results[$ref] = $value;

            if ($value !== null) {
                $cells[$formulas[$ref][0]][$formulas[$ref][1]] = $value;
            }
        }
    }

    return $results;
}

/**
 * One step of Tarjan's strongly connected parts over the formulas, from
 * one formula along the formulas it reads; a finished part is added to
 * $state['parts'], so the parts come out dependencies first.
 *
 * @param string $ref
 * @param array  $state
 * @return void
 */
function pg_office_xlsx_formula_part($ref, &$state)
{
    $state['index'][$ref] = $state['next'];
    $state['low'][$ref] = $state['next'];
    $state['next']++;
    $state['stack'][] = $ref;
    $state['on_stack'][$ref] = true;

    foreach ($state['reads'][$ref] as $other) {
        if (!isset($state['index'][$other])) {
            pg_office_xlsx_formula_part($other, $state);
            $state['low'][$ref] = min($state['low'][$ref], $state['low'][$other]);
        } elseif (isset($state['on_stack'][$other])) {
            $state['low'][$ref] = min($state['low'][$ref], $state['index'][$other]);
        }
    }

    if ($state['low'][$ref] !== $state['index'][$ref]) {
        return;
    }

    $part = array();

    do {
        $member = array_pop($state['stack']);
        unset($state['on_stack'][$member]);
        $part[] = $member;
    } while ($member !== $ref);

    $state['parts'][] = $part;
}

/**
 * A formula's result as the text of its cell's value and the cell type that
 * goes with it.
 *
 * @param float|string|bool|array $value
 * @return array [t attribute or '', value text]
 */
function pg_office_xlsx_formula_result_text($value)
{
    if (pg_office_formula_is_error($value)) {
        return array('e', $value['error']);
    }

    if (is_bool($value)) {
        return array('b', $value ? '1' : '0');
    }

    if (is_string($value)) {
        return array('str', $value);
    }

    // Fifteen digits as Excel shows them, or seventeen when the number
    // needs them to be read back the same.
    $text = pg_office_formula_number_text((float) $value);

    if ((float) $text !== (float) $value) {
        $text = sprintf('%.17G', (float) $value);
    }

    return array('', $text);
}

/**
 * Writes the formulas' results into the sheet's text: a formula cell with a
 * result gets it (its type with it), every other formula cell loses its
 * cached result as pg_office_xlsx_strip_formula_values() takes it out. The
 * rest of the text is kept byte for byte.
 *
 * @param string $xml
 * @param array  $results ref => value or null (pg_office_xlsx_formula_results())
 * @return array|null ok, xml, count; null for markup the match does not read
 */
function pg_office_xlsx_write_formula_results($xml, $results)
{
    if ((strpos($xml, '<!--') !== false) || (strpos($xml, '<![CDATA[') !== false) || (stripos($xml, '<!DOCTYPE') !== false)
        || !preg_match('/<([A-Za-z_][\w.\-]*:)?worksheet(?=[\s>])/', $xml, $root)) {
        return null;
    }

    $prefix = isset($root[1]) ? $root[1] : '';
    $quoted = preg_quote($prefix, '/');
    $count = 0;

    // <c ...>, the formula, then its value when it has one: the same match
    // as pg_office_xlsx_strip_formula_values() with the value optional.
    $attributes = '(?:[^>\/]|\/(?!>))*+';
    $pattern = '/<' . $quoted . 'c(?=[\s>])(' . $attributes . ')>(\s*+)'
        . '(<' . $quoted . 'f(?=[\s>\/])' . $attributes . '(?:\/>|>[^<]*+<\/' . $quoted . 'f>))(\s*+)'
        . '(<' . $quoted . 'v(?=[\s>\/])' . $attributes . '(?:\/>|>[^<]*+<\/' . $quoted . 'v>))?/';

    $out = preg_replace_callback($pattern, function ($match) use ($prefix, $results, &$count) {
        $has_value = isset($match[5]) && ($match[5] !== '');

        if (preg_match('/\svm\s*=/', $match[1])) {
            return $match[0];
        }

        $ref = '';

        if (preg_match('/\sr\s*=\s*["\']([A-Za-z]+\d+)["\']/', $match[1], $address)) {
            $position = pg_office_xlsx_cell($address[1]);
            $ref = ($position === null) ? '' : pg_office_xlsx_column_name($position[1]) . $position[0];
        }

        $attributes = preg_replace('/\st\s*=\s*(?:"[^"]*"|\'[^\']*\')/', '', $match[1]);

        if (($ref === '') || !array_key_exists($ref, $results) || ($results[$ref] === null)) {
            if (!$has_value) {
                return $match[0];
            }

            $count++;

            return '<' . $prefix . 'c' . $attributes . '>' . $match[2] . $match[3] . $match[4];
        }

        list($type, $text) = pg_office_xlsx_formula_result_text($results[$ref]);
        $count++;

        return '<' . $prefix . 'c' . $attributes . (($type !== '') ? ' t="' . $type . '"' : '') . '>' . $match[2] . $match[3] . $match[4]
            . '<' . $prefix . 'v>' . htmlspecialchars($text, ENT_QUOTES | ENT_XML1, 'UTF-8') . '</' . $prefix . 'v>';
    }, $xml);

    return is_string($out) ? array('ok' => true, 'xml' => $out, 'count' => $count) : null;
}

/**
 * Whether a part is well-formed XML, read the way a reader would.
 *
 * @param string $xml
 * @return bool
 */
function pg_office_xml_well_formed($xml)
{
    $reader = new XMLReader();
    $previous = libxml_use_internal_errors(true);
    libxml_clear_errors();
    $ok = (bool) @$reader->XML((string) $xml, null, LIBXML_NONET);

    if ($ok) {
        while (@$reader->read()) {
        }

        $ok = (count(libxml_get_errors()) === 0);
        $reader->close();
    }

    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    return $ok;
}

/* ---------------------------------------------------------------------------
   The package
   --------------------------------------------------------------------------- */

/**
 * The version of a file as the preview hands it out and a save asks for it
 * back: a hash of its bytes.
 *
 * @param string $path
 * @return string '' when it cannot be read
 */
function pg_office_version($path)
{
    $hash = @sha1_file($path);

    return is_string($hash) ? $hash : '';
}

/**
 * Where the new package is built before it takes the old one's place.
 *
 * @return string
 */
function pg_office_edit_temp_directory()
{
    return PG_FUNCTIONS_DIR . '/data/temp';
}

/**
 * Holds a lock on one file's saves, so two saves that both read the same
 * version cannot both write. Waits up to five seconds for a save under way.
 *
 * The lock file goes when its holder lets go (pg_office_edit_unlock()), so
 * a lock taken on a file that is no longer the one at the path guards
 * nothing: the file is opened again and the lock asked for again.
 *
 * @param string $path      the file
 * @param string $directory where the lock file lives
 * @return array|null handle, file
 */
function pg_office_edit_lock($path, $directory)
{
    $file = rtrim($directory, '/\\') . '/office_edit_' . sha1($path) . '.lock';

    for ($attempt = 0; $attempt < 20; $attempt++) {
        $handle = @fopen($file, 'c');

        if ($handle === false) {
            return null;
        }

        if (@flock($handle, LOCK_EX | LOCK_NB)) {
            clearstatcache(true, $file);
            $held = @fstat($handle);
            $now = @stat($file);

            if (($held !== false) && ($now !== false) && ($held['ino'] === $now['ino']) && ($held['dev'] === $now['dev'])) {
                return array('handle' => $handle, 'file' => $file);
            }

            @flock($handle, LOCK_UN);
        }

        fclose($handle);
        usleep(250000);
    }

    return null;
}

/**
 * Lets go of pg_office_edit_lock() and takes its file away, while it is
 * still held, so nothing is left behind in the temporary folder.
 *
 * @param array|null $lock
 */
function pg_office_edit_unlock($lock)
{
    if (is_array($lock) && is_resource($lock['handle'])) {
        @unlink($lock['file']);
        @flock($lock['handle'], LOCK_UN);
        fclose($lock['handle']);
    }
}

/**
 * Whether the file is still the one a save was built from, asked just before
 * the new package takes its place. The edit lock is only between Office
 * saves: a rename, a move to the Recycle Bin or a file written over it while
 * a large workbook was rebuilt would otherwise be undone by the save.
 *
 * @param string $path
 * @param string $version pg_office_version() of the file the save read
 * @return bool
 */
function pg_office_still($path, $version)
{
    clearstatcache(true, $path);

    return ($version !== '') && hash_equals(pg_office_version($path), $version);
}

/**
 * Puts the new package in the old one's place. A rename is one step; on
 * Windows a file another process holds open cannot be renamed over, and
 * writing into it in place is the way left. The old bytes are put aside
 * first then, so a copy that stops half way is undone; and when even that
 * fails, both copies stay in the temporary folder rather than the only
 * whole one being deleted.
 *
 * @param string $new
 * @param string $path
 * @return bool
 */
function pg_office_replace_file($new, $path)
{
    $mode = @fileperms($path);
    $done = @rename($new, $path);

    if (!$done) {
        $old = $new . '.old';

        if (!@copy($path, $old)) {
            @unlink($old);
            @unlink($new);

            return false;
        }

        if (@copy($new, $path)) {
            @unlink($new);
            @unlink($old);
            $done = true;
        } elseif (@copy($old, $path)) {
            @unlink($old);
            @unlink($new);
        }
    }

    clearstatcache(true, $path);

    if ($done && ($mode !== false)) {
        function_exists('chmod') && @chmod($path, $mode & 0777);
    }

    return $done;
}

/**
 * The message for a refused save, by its reason.
 *
 * @param string $code
 * @param string $cell  the cell concerned, when there is one
 * @param string $sheet the sheet's name, when there is one
 * @return string
 */
function pg_office_edit_message($code, $cell = '', $sheet = '')
{
    switch ($code) {
        case 'ready':
            return lang('This server cannot change spreadsheets (the PHP zip or xml extension is missing).');
        case 'changed':
            return lang('The file was changed after you opened it. Close the window and open the file again, then make your changes.');
        case 'busy':
            return lang('The file is being saved by someone else. Try again in a moment.');
        case 'signed':
            return lang('The file is digitally signed. Changing it here would break the signature.');
        case 'password':
            return lang('The file has a password to change it, so its cells are not changed here.');
        case 'many':
            return lang(array('string' => 'Too many cells were changed at once. Save at most {var:1} cells at a time.', 'vars' => array(PG_OFFICE_EDIT_MAX_CHANGES)));
        case 'steps':
            return lang(array('string' => 'Too many changes of formats, rows, columns and sheets were made at once. Save at most {var:1} at a time.', 'vars' => array(PG_OFFICE_EDIT_MAX_STEPS)));
        case 'long':
            return lang(array('string' => 'The text in cell {var:1} is longer than a spreadsheet cell can hold.', 'vars' => array($cell)));
        case 'text':
            return lang(array('string' => 'The text in cell {var:1} could not be read.', 'vars' => array($cell)));
        case 'locked':
            return lang(array('string' => 'Cell {var:1} on sheet {var:2} cannot be changed here.', 'vars' => array($cell, $sheet)));
        case 'sheet':
            return lang(array('string' => 'Sheet {var:1} cannot be changed here.', 'vars' => array($sheet)));
        case 'missing':
            return lang(array('string' => 'Cell {var:1} on sheet {var:2} is not in the file.', 'vars' => array($cell, $sheet)));
        case 'large':
            return lang(array('string' => 'Sheet {var:1} is too large to change here.', 'vars' => array($sheet)));
    }

    if (strpos((string) $code, 'format_') === 0) {
        return pg_office_format_message($code, $sheet);
    }

    if (strpos((string) $code, 'sheets_') === 0) {
        return pg_office_sheets_message($code, $sheet);
    }

    if (strpos((string) $code, 'size_') === 0) {
        return pg_office_size_message($code, $sheet);
    }

    return pg_office_shift_message($code, $cell, $sheet);
}

/**
 * The message for a refused insert or delete of a row or column.
 *
 * @param string $code
 * @param string $cell
 * @param string $sheet
 * @return string
 */
function pg_office_shift_message($code, $cell, $sheet)
{
    $vars = array($cell, $sheet);

    switch ($code) {
        case 'shift_table':
            return lang(array('string' => 'Sheet {var:2} has a table, so its rows and columns are not inserted or deleted here.', 'vars' => $vars));
        case 'shift_pivot':
            return lang(array('string' => 'Sheet {var:2} has a pivot table, so its rows and columns are not inserted or deleted here.', 'vars' => $vars));
        case 'shift_name':
            return lang(array('string' => 'A defined name of the workbook points to sheet {var:2}, so its rows and columns are not inserted or deleted here.', 'vars' => $vars));
        case 'shift_other':
            return lang(array('string' => 'Another sheet, a chart or a pivot table points to sheet {var:2}, so its rows and columns are not inserted or deleted here.', 'vars' => $vars));
        case 'shift_cross':
            return lang(array('string' => 'The merged cells or the array formula {var:1} on sheet {var:2} lie across this row or column, so it is not inserted or deleted here.', 'vars' => $vars));
        case 'shift_formula':
            return lang(array('string' => 'The formula in cell {var:1} on sheet {var:2} cannot be moved here, so this row or column is not inserted or deleted.', 'vars' => $vars));
        case 'shift_format':
            return lang(array('string' => 'Sheet {var:2} has conditional formatting, so its rows and columns are not inserted or deleted here.', 'vars' => $vars));
        case 'shift_validation':
            return lang(array('string' => 'Sheet {var:2} has data validation, so its rows and columns are not inserted or deleted here.', 'vars' => $vars));
        case 'shift_filter':
            return lang(array('string' => 'Sheet {var:2} has a filter, so its rows and columns are not inserted or deleted here.', 'vars' => $vars));
        case 'shift_drawing':
            return lang(array('string' => 'Sheet {var:2} has pictures, charts, shapes or comments, so its rows and columns are not inserted or deleted here.', 'vars' => $vars));
        case 'shift_part':
            return lang(array('string' => 'Sheet {var:2} holds parts that are not moved here, so its rows and columns are not inserted or deleted here.', 'vars' => $vars));
        case 'shift_protected':
            return lang(array('string' => 'Sheet {var:2} is protected, so its rows and columns are not inserted or deleted here.', 'vars' => $vars));
        case 'shift_full':
            return lang(array('string' => 'Sheet {var:2} has no room: a cell is in its last row or column.', 'vars' => $vars));
    }

    return lang('The file could not be saved.');
}

/**
 * The refusals that belong to the whole workbook or the whole save, not to
 * one change of the list: their message is not given a place.
 *
 * @return string[]
 */
function pg_office_xlsx_save_list_codes()
{
    return array('ready', 'none', 'many', 'steps', 'busy', 'signed', 'password', 'read', 'save');
}

/**
 * Reads the ordered list a workbook save sends into the steps it is applied
 * in. Cells next to each other in the list are one step (a cell named twice
 * takes the last value); a format range, an inserted or deleted row or
 * column, and a sheet added, renamed, deleted or moved are a step each. Each
 * step keeps its place in the list (0-based), and a cell step the place of
 * every cell, so a refusal can name the change it came from.
 *
 * @param mixed $changes list of cell changes [sheet, name, cell, value] and of
 *                       changes with an op (format, insert, delete, sheet_add,
 *                       sheet_rename, sheet_delete, sheet_move, width, height,
 *                       freeze)
 * @return array ok, steps (kind cells|format|shift|sheets|size, at, request, places);
 *               or ok false, code, at (null when it is the whole list), cell
 */
function pg_office_xlsx_save_steps($changes)
{
    $refuse = function ($code, $at = null, $cell = '') {
        return array('ok' => false, 'code' => $code, 'at' => $at, 'cell' => $cell);
    };

    if (!is_array($changes) || empty($changes)) {
        return $refuse('none');
    }

    if (count($changes) > PG_OFFICE_EDIT_MAX_CHANGES) {
        return $refuse('many');
    }

    $steps = array();

    foreach (array_values($changes) as $place => $change) {
        if (is_array($change) && isset($change['op'])) {
            if (count($steps) >= PG_OFFICE_EDIT_MAX_STEPS) {
                return $refuse('steps');
            }

            $format = pg_office_format_request($change);

            if ($format !== null) {
                $range = $format['range'];

                if ((($range[2] - $range[0] + 1) * ($range[3] - $range[1] + 1)) > PG_OFFICE_EDIT_MAX_CHANGES) {
                    return $refuse('many', $place);
                }

                $steps[] = array('kind' => 'format', 'at' => $place, 'request' => $format);
                continue;
            }

            $sheets = pg_office_sheets_request($change);

            if ($sheets !== null) {
                $steps[] = array('kind' => 'sheets', 'at' => $place, 'request' => $sheets);
                continue;
            }

            $shift = pg_office_shift_request($change);

            if ($shift !== null) {
                $steps[] = array('kind' => 'shift', 'at' => $place, 'request' => $shift);
                continue;
            }

            $size = pg_office_size_request($change);

            if ($size !== null) {
                $steps[] = array('kind' => 'size', 'at' => $place, 'request' => $size);
                continue;
            }

            return $refuse('none', $place);
        }

        if (!is_array($change) || !isset($change['sheet'], $change['cell']) || !is_scalar($change['sheet']) || !is_string($change['cell'])) {
            return $refuse('none', $place);
        }

        $position = pg_office_xlsx_cell(strtoupper($change['cell']));
        $value = isset($change['value']) ? $change['value'] : '';

        if (is_int($value) || is_float($value)) {
            $value = (string) $value;
        }

        $text = pg_office_xlsx_clean_text($value);

        if (($position === null) || ($position[1] >= PG_OFFICE_MAX_COLUMNS)) {
            return $refuse('none', $place);
        }

        $reference = pg_office_xlsx_column_name($position[1]) . $position[0];

        if ($text === null) {
            return $refuse('text', $place, $reference);
        }

        if (mb_strlen($text, 'UTF-8') > PG_OFFICE_EDIT_MAX_TEXT) {
            return $refuse('long', $place, $reference);
        }

        $last = count($steps) - 1;

        if (($last < 0) || ($steps[$last]['kind'] !== 'cells')) {
            if (count($steps) >= PG_OFFICE_EDIT_MAX_STEPS) {
                return $refuse('steps');
            }

            $steps[] = array('kind' => 'cells', 'at' => $place, 'request' => array(), 'places' => array());
            $last++;
        }

        $sheet = (int) $change['sheet'];
        $steps[$last]['request'][$sheet]['name'] = isset($change['name']) ? (string) $change['name'] : null;
        $steps[$last]['request'][$sheet]['rows'][$position[0]][$position[1]] = $text;
        $steps[$last]['places'][] = array($place, $reference);
    }

    return array('ok' => true, 'steps' => $steps);
}

/**
 * Writes an ordered list of changes into a workbook on disk: cells, the
 * format of ranges, rows and columns inserted or deleted, sheets added,
 * renamed, deleted or moved. Each change is applied to the workbook as the
 * one before it left it, so a position or a sheet name in the list is the
 * workbook's at that point of the list. All of them are written under one
 * lock and one version check, on one copy that takes the file's place only
 * when every change went in: a refusal writes nothing and names the change's
 * place in the list (at, 0-based).
 *
 * @param string $path      the workbook
 * @param array  $changes   pg_office_xlsx_save_steps()
 * @param string $version   what the person opened (pg_office_version())
 * @param string $directory where the new package is built; data/temp when ''
 * @return array ok, code, error, size, version, changed, at
 */
function pg_office_xlsx_save($path, $changes, $version, $directory = '')
{
    $fail = function ($code, $cell = '', $sheet = '') {
        return array('ok' => false, 'code' => $code, 'error' => pg_office_edit_message($code, $cell, $sheet), 'size' => 0, 'version' => '', 'changed' => 0);
    };

    if (!pg_office_ready()) {
        return $fail('ready') + array('at' => null);
    }

    $plan = pg_office_xlsx_save_steps($changes);

    if (!$plan['ok']) {
        $result = $fail($plan['code'], $plan['cell']) + array('at' => $plan['at']);
    } else {
        $directory = ($directory !== '') ? $directory : pg_office_edit_temp_directory();

        if (!is_dir($directory)) {
            @mkdir($directory, 0755, true);
        }

        $lock = pg_office_edit_lock($path, $directory);

        if ($lock === null) {
            return $fail('busy') + array('at' => null);
        }

        $result = pg_office_xlsx_save_list($path, $plan['steps'], (string) $version, $directory, $fail);
        pg_office_edit_unlock($lock);
    }

    if (!$result['ok'] && in_array($result['code'], pg_office_xlsx_save_list_codes(), true)) {
        $result['at'] = null;
    }

    if (!$result['ok'] && ($result['at'] !== null) && (count($changes) > 1)) {
        $result['error'] = lang(array('string' => 'Change {var:1} of {var:2} was not saved. {var:3}', 'vars' => array($result['at'] + 1, count($changes), $result['error'])));
    }

    return $result;
}

/**
 * The part of pg_office_xlsx_save() that runs under the file's lock. One
 * step is written into the file as before; several are written one after
 * the other into a copy, which takes the file's place at the end.
 *
 * @param string   $path
 * @param array    $steps     pg_office_xlsx_save_steps()
 * @param string   $version
 * @param string   $directory
 * @param callable $fail
 * @return array ok, code, error, size, version, changed, at
 */
function pg_office_xlsx_save_list($path, $steps, $version, $directory, $fail)
{
    if (($version === '') || !hash_equals(pg_office_version($path), $version)) {
        return $fail('changed') + array('at' => null);
    }

    if (count($steps) === 1) {
        return pg_office_xlsx_save_step($path, $steps[0], $version, $directory, $fail);
    }

    $work = rtrim($directory, '/\\') . '/office_edit_' . bin2hex(random_bytes(8)) . '.work';

    if (!@copy($path, $work)) {
        return $fail('save') + array('at' => null);
    }

    $changed = 0;

    foreach ($steps as $step) {
        $result = pg_office_xlsx_save_step($work, $step, pg_office_version($work), $directory, $fail);

        if (!$result['ok']) {
            @unlink($work);

            return $result;
        }

        $changed += (int) $result['changed'];
    }

    if (!pg_office_still($path, $version)) {
        @unlink($work);

        return $fail('changed') + array('at' => null);
    }

    if (!pg_office_replace_file($work, $path)) {
        return $fail('save') + array('at' => null);
    }

    return array('ok' => true, 'code' => '', 'error' => '', 'size' => (int) @filesize($path), 'version' => pg_office_version($path), 'changed' => $changed, 'at' => null);
}

/**
 * Writes one step of a save's list into a workbook on disk with the writer
 * of its kind (cells here, includes/fn/office_format.php,
 * office_shift.php, office_sheets.php, office_size.php) and that writer's refusals. A refused
 * cell is traced back to the last change of the step that named it.
 *
 * @param string   $path
 * @param array    $step      one of pg_office_xlsx_save_steps()
 * @param string   $version   the version of $path now
 * @param string   $directory
 * @param callable $fail
 * @return array ok, code, error, size, version, changed, at
 */
function pg_office_xlsx_save_step($path, $step, $version, $directory, $fail)
{
    $refused_cell = '';

    $step_fail = function ($code, $cell = '', $sheet = '') use ($fail, &$refused_cell) {
        $refused_cell = (string) $cell;

        return $fail($code, $cell, $sheet);
    };

    $result = pg_office_save_package($path, $version, $directory, $step_fail, function ($zip, $spool) use ($step, $step_fail) {
        switch ($step['kind']) {
            case 'format':
                return pg_office_xlsx_format_parts($zip, $step['request'], $step_fail, $spool);
            case 'sheets':
                return pg_office_xlsx_sheets_parts($zip, $step['request'], $step_fail, $spool);
            case 'shift':
                return pg_office_xlsx_shift_parts($zip, $step['request'], $step_fail, $spool);
            case 'size':
                return pg_office_xlsx_size_parts($zip, $step['request'], $step_fail, $spool);
        }

        return pg_office_xlsx_save_parts($zip, $step['request'], $step_fail, $spool);
    });

    $result['at'] = null;

    if (!$result['ok']) {
        $result['at'] = $step['at'];

        if (($step['kind'] === 'cells') && ($refused_cell !== '')) {
            foreach ($step['places'] as $place) {
                if ($place[1] === $refused_cell) {
                    $result['at'] = $place[0];
                }
            }
        }
    }

    return $result;
}

/**
 * A key that tells live objects apart, for a set of the nodes a save
 * changed. spl_object_id() where PHP has it (7.2+); spl_object_hash(),
 * deprecated in 8.6, only on PHP 7.1, which lacks the other.
 *
 * @param object $object
 * @return int|string
 */
function pg_office_object_key($object)
{
    if (function_exists('spl_object_id')) {
        return spl_object_id($object); // phpcs:ignore PHPCompatibility.FunctionUse.NewFunctions.spl_object_idFound -- guarded by function_exists()
    }

    return spl_object_hash($object); // phpcs:ignore PHPCompatibility.FunctionUse.RemovedFunctions.spl_object_hashDeprecated -- PHP 7.1 only, where spl_object_id() is missing and this is not deprecated
}

/**
 * Writes the parts a save changed into the package, for a workbook and a
 * document alike, under the file's lock: the version the person opened must
 * still be the file's, $prepare works out the changed parts from the open
 * package and writes each to a file of its own (so only one part is held in
 * memory at a time), and the new package is built beside the old one as a
 * copy with those parts put in, read back, and only then put in its place.
 * The part files are removed afterwards, whatever happened.
 *
 * @param string   $path
 * @param string   $version   what the person opened (pg_office_version())
 * @param string   $directory where the copy and the part files are written
 * @param callable $fail      the refusal builder of the caller
 * @param callable $prepare   function (ZipArchive $zip, callable $spool): ok, parts (part name => file), removed (optional, part names taken out), changed; or a refusal. $spool(string $xml) writes a part and gives its file, or null.
 * @return array ok, code, error, size, version, changed
 */
function pg_office_save_package($path, $version, $directory, $fail, $prepare)
{
    if (($version === '') || !hash_equals(pg_office_version($path), $version)) {
        return $fail('changed');
    }

    $zip = pg_office_open($path, $error);

    if ($zip === null) {
        return array('ok' => false, 'code' => 'read', 'error' => $error, 'size' => 0, 'version' => '', 'changed' => 0);
    }

    $spooled = array();

    $spool = function ($xml) use ($directory, &$spooled) {
        $file = rtrim($directory, '/\\') . '/office_edit_' . bin2hex(random_bytes(8)) . '.part';
        $spooled[] = $file;

        return (@file_put_contents($file, $xml) === strlen($xml)) ? $file : null;
    };

    try {
        $result = $prepare($zip, $spool);
        $zip->close();

        if (!$result['ok']) {
            return $result;
        }

        // Parts worked out of one file are not put into another.
        if (!pg_office_still($path, $version)) {
            return $fail('changed');
        }

        // The new package is a copy of the old one with the changed parts
        // put in; every other entry is carried across as it was stored.
        $new = rtrim($directory, '/\\') . '/office_edit_' . bin2hex(random_bytes(8)) . '.tmp';

        if (!@copy($path, $new)) {
            return $fail('save');
        }

        $package = new ZipArchive();

        if ($package->open($new) !== true) {
            @unlink($new);
            return $fail('save');
        }

        // A part a change takes out (a deleted sheet's) goes first.
        foreach ((isset($result['removed']) ? $result['removed'] : array()) as $name) {
            if (($package->locateName($name) !== false) && !$package->deleteName($name)) {
                $package->close();
                @unlink($new);
                return $fail('save');
            }
        }

        foreach ($result['parts'] as $name => $file) {
            if (!$package->addFile($file, $name)) {
                $package->close();
                @unlink($new);
                return $fail('save');
            }

            if (method_exists($package, 'setCompressionName')) {
                $package->setCompressionName($name, ZipArchive::CM_DEFLATE);
            }
        }

        if (!$package->close()) {
            @unlink($new);
            return $fail('save');
        }

        // Only a package that reads back takes the old one's place.
        $check = pg_office_open($new, $error);

        if ($check === null) {
            @unlink($new);
            return $fail('save');
        }

        $check->close();

        if (!pg_office_still($path, $version)) {
            @unlink($new);
            return $fail('changed');
        }

        if (!pg_office_replace_file($new, $path)) {
            return $fail('save');
        }

        return array('ok' => true, 'code' => '', 'error' => '', 'size' => (int) @filesize($path), 'version' => pg_office_version($path), 'changed' => $result['changed']);
    } finally {
        foreach ($spooled as $file) {
            @unlink($file);
        }
    }
}

/**
 * Works out every part a save changes and writes each to a file: the sheets
 * with changed cells (their simple formulas worked out again,
 * pg_office_xlsx_work_formulas()), every worksheet whose formulas cached
 * results, and the workbook with its recalculation mark.
 *
 * @param ZipArchive $zip    open on the workbook
 * @param array      $wanted sheet position => [name, rows => [row => [column => text]]]
 * @param callable   $fail
 * @param callable   $spool  writes a part to a file (pg_office_save_package())
 * @return array ok, parts (part name => file), changed; or a refusal
 */
function pg_office_xlsx_save_parts($zip, $wanted, $fail, $spool)
{
    if (pg_office_signed($zip)) {
        return $fail('signed');
    }

    $sheets = pg_office_xlsx_sheets($zip, $refused);
    $styles = pg_office_xlsx_style_kinds($zip, $styles_refused);
    pg_office_refuse($refused, $styles_refused);

    // Without the styles a typed value cannot be stored as its cell is
    // formatted; without the workbook part there is nothing to mark.
    if ($refused !== '') {
        return array('ok' => false, 'code' => 'read', 'error' => pg_office_refusal_error($refused), 'size' => 0, 'version' => '', 'changed' => 0);
    }

    $workbook = (string) pg_zip_entry_contents($zip, pg_sheet_xlsx_workbook($zip)['part'], PG_OFFICE_MAX_DOM, $unread);

    if (pg_office_xlsx_write_reserved($workbook)) {
        return $fail('password');
    }

    $date1904 = pg_office_xlsx_date1904($workbook);
    $parts = array();
    $changed = 0;
    $dropped = array();

    // The shared strings, read once and only when a formula reads a cell
    // that holds one, held to the preview's limits.
    $strings_read = false;
    $strings_list = null;
    $strings = function () use ($zip, &$strings_read, &$strings_list) {
        if (!$strings_read) {
            $strings_read = true;
            $list = pg_office_xlsx_strings((string) $zip->filename, pg_sheet_xlsx_part($zip, 'sharedstrings', 'xl/sharedStrings.xml'));
            $strings_list = is_array($list) ? $list : null;
        }

        return $strings_list;
    };

    foreach ($wanted as $index => $sheet_changes) {
        if (!isset($sheets[$index]) || (($sheet_changes['name'] !== null) && ($sheet_changes['name'] !== $sheets[$index]['name']))) {
            return $fail('changed');
        }

        $sheet = $sheets[$index];

        if ($sheet['type'] !== 'worksheet') {
            return $fail('sheet', '', $sheet['name']);
        }

        $stat = $zip->statName($sheet['part']);

        if (($stat === false) || ((int) $stat['size'] > PG_OFFICE_EDIT_MAX_PART)) {
            return $fail('large', '', $sheet['name']);
        }

        $xml = (string) pg_zip_entry_contents($zip, $sheet['part'], PG_OFFICE_EDIT_MAX_PART, $unread);
        $reader = new XMLReader();

        if (($xml === '') || !@$reader->XML($xml, null, LIBXML_NONET)) {
            return $fail('sheet', '', $sheet['name']);
        }

        $scan = pg_office_xlsx_scan($reader, 0, array());
        $reader->close();

        if (!$scan['addressed'] || $scan['unusual']) {
            return $fail('sheet', '', $sheet['name']);
        }

        $bound = pg_office_xlsx_bound_ranges($zip, $sheet['part'], $bound_refused);

        if ($bound_refused === 'damaged') {
            return $fail('sheet', '', $sheet['name']);
        }

        if ($scan['crowded'] || ($bound === null)) {
            return $fail('large', '', $sheet['name']);
        }

        foreach ($sheet_changes['rows'] as $row => $columns) {
            foreach ($columns as $column => $text) {
                if (pg_office_xlsx_range_lock($row, $column, $scan, $bound) !== '') {
                    return $fail('locked', pg_office_xlsx_column_name($column) . $row, $sheet['name']);
                }

                $changed++;
            }
        }

        $patched = pg_office_xlsx_patch_sheet($xml, $sheet_changes['rows'], array(
            'styles' => $styles,
            'date1904' => $date1904,
            'protected' => $scan['protected'],
            'language' => (string) lang(array('info' => true)),
        ));

        unset($xml);

        if (!$patched['ok']) {
            if (in_array($patched['error'], array('locked', 'missing'), true)) {
                return $fail($patched['error'], $patched['cell'], $sheet['name']);
            }

            return $fail(($patched['error'] === 'large') ? 'large' : 'sheet', '', $sheet['name']);
        }

        if (!empty($patched['dropped'])) {
            $dropped[$sheet['name']] = $patched['dropped'];
        }

        // The sheet's simple formulas are worked out again; the others
        // lose their cached results.
        $stripped = pg_office_xlsx_work_formulas($patched['xml'], $strings);
        $xml = $stripped['ok'] ? $stripped['xml'] : $patched['xml'];
        unset($patched, $stripped);

        if (!pg_office_xml_well_formed($xml)) {
            return $fail('sheet', '', $sheet['name']);
        }

        $file = $spool($xml);
        unset($xml);

        if ($file === null) {
            return $fail('save');
        }

        $parts[$sheet['part']] = $file;
    }

    $removed = array();

    if (!empty($dropped)) {
        $chain = pg_office_xlsx_chain_parts($zip, $workbook, $dropped, $spool);

        if ($chain === false) {
            return $fail('save');
        }

        $parts = array_merge($parts, $chain['parts']);
        $removed = $chain['removed'];
    }

    $result = pg_office_xlsx_recalc_parts($zip, $sheets, $parts, $workbook, $fail, $spool, $changed);

    if ($result['ok']) {
        $result['removed'] = $removed;
    }

    return $result;
}

/**
 * The calculation chain without the cells whose formula a save took away
 * (a value typed over it, or Delete). Excel lists every formula cell there
 * and reports a damaged file when an entry names a cell without one. An
 * entry naming no sheet belongs to the sheet of the one before it, so an
 * entry kept after a dropped one that named its sheet names it itself. When
 * no entry is left the chain goes, with its relationship and content type,
 * as a workbook without formulas has none.
 *
 * @param ZipArchive $zip
 * @param string     $workbook the workbook part
 * @param array      $dropped  sheet name => [cell reference, ...]
 * @param callable   $spool
 * @return array|false parts (part name => file), removed (part names); false when the chain cannot be read or written
 */
function pg_office_xlsx_chain_parts($zip, $workbook, $dropped, $spool)
{
    $out = array('parts' => array(), 'removed' => array());
    $name = 'xl/calcChain.xml';

    if ($zip->locateName($name) === false) {
        return $out;
    }

    // The chain names a sheet by its id.
    $drop = array();

    if (preg_match_all('/<(?:[\w.\-]+:)?sheet(?=[\s\/>])[^>]*>/', (string) $workbook, $tags)) {
        foreach ($tags[0] as $tag) {
            $sheet = pg_office_shift_attr($tag, 'name');
            $id = pg_office_shift_attr($tag, 'sheetId');

            if (($sheet !== null) && ($id !== null) && isset($dropped[$sheet])) {
                $drop[$id] = array_flip($dropped[$sheet]);
            }
        }
    }

    $xml = pg_zip_entry_contents($zip, $name, PG_OFFICE_EDIT_MAX_PART, $unread);

    if (!is_string($xml) || !preg_match('/<([A-Za-z_][\w.\-]*:)?calcChain(?=[\s>])/', $xml, $root)) {
        return false;
    }

    $current = '';
    $carry = false;
    $left = 0;

    $chain = pg_office_shift_elements($xml, isset($root[1]) ? $root[1] : '', 'c', function ($element, $tag) use ($drop, &$current, &$carry, &$left) {
        $own = pg_office_shift_attr($tag, 'i');
        $current = ($own !== null) ? $own : $current;
        $position = pg_office_xlsx_cell(strtoupper((string) pg_office_shift_attr($tag, 'r')));
        $ref = ($position === null) ? '' : pg_office_xlsx_column_name($position[1]) . $position[0];

        if (isset($drop[$current][$ref])) {
            $carry = $carry || ($own !== null);

            return '';
        }

        $left++;

        if ($carry && ($own === null)) {
            $carry = false;

            return substr_replace($element, preg_replace('/\s*\/?>$/', ' i="' . htmlspecialchars($current, ENT_QUOTES | ENT_XML1, 'UTF-8') . '"$0', $tag, 1), 0, strlen($tag));
        }

        $carry = false;

        return null;
    });

    if (($chain === null) || !pg_office_xml_well_formed($chain)) {
        return false;
    }

    if ($chain === $xml) {
        return $out;
    }

    if ($left > 0) {
        $file = $spool($chain);

        if ($file === null) {
            return false;
        }

        $out['parts'][$name] = $file;

        return $out;
    }

    return pg_office_xlsx_chain_removal($zip, $spool);
}

/**
 * The calculation chain taken out of a workbook, with its relationship and
 * content type: what a save writes when no entry of the chain is left, as a
 * workbook without formulas has none and Excel reports an empty chain as
 * damage.
 *
 * @param ZipArchive $zip
 * @param callable   $spool
 * @return array|false parts (part name => file), removed (part names); false when they cannot be read or written
 */
function pg_office_xlsx_chain_removal($zip, $spool)
{
    $out = array('parts' => array(), 'removed' => array());
    $name = 'xl/calcChain.xml';
    $book = pg_sheet_xlsx_workbook($zip);
    $ids = array();

    foreach (pg_office_rels($zip, $book['rels']) as $id => $rel) {
        if ($rel['type'] === 'calcchain') {
            $ids[] = $id;
        }
    }

    $rels = pg_office_sheets_drop((string) pg_zip_entry_contents($zip, $book['rels'], PG_OFFICE_MAX_DOM, $unread), 'Relationship', 'Id', $ids);
    $types = pg_office_sheets_drop((string) pg_zip_entry_contents($zip, '[Content_Types].xml', PG_OFFICE_MAX_DOM, $unread), 'Override', 'PartName', array('/' . $name));

    if (!is_string($rels) || !is_string($types) || !pg_office_xml_well_formed($rels) || !pg_office_xml_well_formed($types)) {
        return false;
    }

    foreach (array($book['rels'] => $rels, '[Content_Types].xml' => $types) as $part => $text) {
        $file = $spool($text);

        if ($file === null) {
            return false;
        }

        $out['parts'][$part] = $file;
    }

    $out['removed'][] = $name;

    return $out;
}

/**
 * The parts every workbook save adds to the ones it changed: a formula on
 * any sheet may read a changed cell, so the results the formulas cached come
 * out of the other worksheets too (a sheet too large to read whole here
 * keeps its own; Excel still works them out again on opening, as the
 * workbook is marked to), and the workbook gets its recalculation mark.
 *
 * @param ZipArchive $zip
 * @param array      $sheets   pg_office_xlsx_sheets()
 * @param array      $parts    part name => file, written already
 * @param string     $workbook the workbook part (pg_sheet_xlsx_workbook())
 * @param callable   $fail
 * @param callable   $spool
 * @param int        $changed
 * @return array ok, parts, changed; or a refusal
 */
function pg_office_xlsx_recalc_parts($zip, $sheets, $parts, $workbook, $fail, $spool, $changed)
{
    foreach ($sheets as $sheet) {
        if (($sheet['type'] !== 'worksheet') || isset($parts[$sheet['part']])) {
            continue;
        }

        $stat = $zip->statName($sheet['part']);

        if (($stat === false) || ((int) $stat['size'] > PG_OFFICE_EDIT_MAX_PART)) {
            continue;
        }

        $stripped = pg_office_xlsx_strip_formula_values((string) pg_zip_entry_contents($zip, $sheet['part'], PG_OFFICE_EDIT_MAX_PART, $unread));

        if ($stripped['ok'] && ($stripped['count'] > 0) && pg_office_xml_well_formed($stripped['xml'])) {
            $file = $spool($stripped['xml']);

            if ($file === null) {
                return $fail('save');
            }

            $parts[$sheet['part']] = $file;
        }

        unset($stripped);
    }

    $workbook = pg_office_xlsx_patch_workbook($workbook);

    if (($workbook === null) || !pg_office_xml_well_formed($workbook)) {
        return $fail('save');
    }

    $file = $spool($workbook);

    if ($file === null) {
        return $fail('save');
    }

    $parts[pg_sheet_xlsx_workbook($zip)['part']] = $file;

    return array('ok' => true, 'parts' => $parts, 'changed' => $changed);
}

/* ---------------------------------------------------------------------------
   Documents: the text of a paragraph
   --------------------------------------------------------------------------- */

/**
 * The largest main document part changed here, in bytes unpacked: it is
 * read whole with DOM, which takes several times its size in memory. No more
 * than PG_OFFICE_MAX_DOM, past which the preview reads only its beginning.
 */
define('PG_OFFICE_EDIT_MAX_DOCUMENT', 8 * 1024 * 1024);

/**
 * The most paragraphs one save may change, and the longest text a paragraph
 * may be given, in characters.
 */
define('PG_OFFICE_EDIT_MAX_PARAGRAPHS', 2000);
define('PG_OFFICE_EDIT_MAX_PARAGRAPH', 100000);

/**
 * The paragraphs of a document in document order: every paragraph element
 * of the main part's own namespace, those in tables and text boxes too. A
 * paragraph's position in this list is how the preview and a save name it,
 * so both sides count the same way.
 *
 * @param DOMDocument $document word/document.xml
 * @return DOMElement[]
 */
function pg_office_docx_paragraphs($document)
{
    $out = array();

    if (!$document->documentElement) {
        return $out;
    }

    foreach ($document->getElementsByTagNameNS((string) $document->documentElement->namespaceURI, 'p') as $paragraph) {
        $out[] = $paragraph;
    }

    return $out;
}

/**
 * Why an element inside a paragraph keeps the paragraph from being changed
 * here, by its local name.
 *
 * @param string $local
 * @return string tracked, field, comment, note, object, control or other
 */
function pg_office_docx_lock_reason($local)
{
    if (in_array($local, array('ins', 'del', 'moveFrom', 'moveTo', 'rPrChange', 'delText', 'delInstrText', 'moveFromRangeStart', 'moveFromRangeEnd', 'moveToRangeStart', 'moveToRangeEnd'), true)) {
        return 'tracked';
    }

    if (in_array($local, array('fldChar', 'instrText', 'fldSimple', 'fldData'), true)) {
        return 'field';
    }

    if (in_array($local, array('commentRangeStart', 'commentRangeEnd', 'commentReference', 'annotationRef'), true)) {
        return 'comment';
    }

    if (in_array($local, array('footnoteReference', 'endnoteReference', 'footnoteRef', 'endnoteRef', 'separator', 'continuationSeparator'), true)) {
        return 'note';
    }

    if (in_array($local, array('sdt', 'customXml', 'smartTag'), true)) {
        return 'control';
    }

    if (in_array($local, array('drawing', 'pict', 'object', 'sym', 'ptab', 'oMath', 'oMathPara', 'AlternateContent', 'contentPart', 'ruby', 'pgNum', 'subDoc',
        'dayShort', 'dayLong', 'monthShort', 'monthLong', 'yearShort', 'yearLong'), true)) {
        return 'object';
    }

    return 'other';
}

/**
 * Whether formatting holds a tracked change: a run's or a paragraph mark's
 * properties recorded as inserted, deleted or moved, or an earlier version
 * of them kept for review (rPrChange, pPrChange and the like).
 *
 * @param DOMElement $properties rPr or pPr
 * @return bool
 */
function pg_office_docx_tracked_props($properties)
{
    foreach ($properties->getElementsByTagNameNS('*', '*') as $node) {
        if (in_array($node->localName, array('ins', 'del', 'moveFrom', 'moveTo'), true) || (substr($node->localName, -6) === 'Change')) {
            return true;
        }
    }

    return false;
}

/**
 * Why the place a paragraph sits in keeps it from being changed here: a
 * content control or custom XML (whose text a form or a data binding owns,
 * and which may be locked), a text box (written twice, for new and for old
 * readers), or a table cell hidden under merged cells.
 *
 * @param DOMElement $paragraph
 * @return string '' when nothing; control, object or merged
 */
function pg_office_docx_place_lock($paragraph)
{
    for ($node = $paragraph->parentNode; $node instanceof DOMElement; $node = $node->parentNode) {
        switch ($node->localName) {
            case 'sdt':
            case 'sdtContent':
            case 'customXml':
                return 'control';

            case 'txbxContent':
            case 'AlternateContent':
            case 'drawing':
            case 'pict':
                return 'object';

            case 'tc':
                foreach ($node->childNodes as $properties) {
                    if (!($properties instanceof DOMElement) || ($properties->localName !== 'tcPr')) {
                        continue;
                    }

                    foreach ($properties->childNodes as $merge) {
                        if (($merge instanceof DOMElement) && in_array($merge->localName, array('vMerge', 'hMerge'), true)
                            && (strtolower(pg_office_attr($merge, 'val')) !== 'restart')) {
                            return 'merged';
                        }
                    }
                }
                break;
        }
    }

    return '';
}

/**
 * Reads one run for an edit: adds its text to the paragraph's and the run to
 * the paragraph's list, or says why the paragraph cannot be changed.
 *
 * The text is what a person types: a tab is a tab, a line break inside the
 * paragraph a new line, a non-breaking and an optional hyphen their own
 * characters. A page or column break, a picture, a field, a footnote mark
 * and the like are more than text.
 *
 * @param DOMElement $run
 * @param array      $out pg_office_docx_paragraph_edit() being built
 */
function pg_office_docx_run_edit($run, &$out)
{
    $text = '';

    foreach ($run->childNodes as $child) {
        if (!($child instanceof DOMElement)) {
            continue;
        }

        switch ($child->localName) {
            case 'rPr':
                if (pg_office_docx_tracked_props($child)) {
                    $out['lock'] = ($out['lock'] !== '') ? $out['lock'] : 'tracked';
                }
                break;

            case 't':
                // A line end written inside the text itself is white space
                // to a word processor, not a line break (that is w:br).
                $text .= str_replace(array("\r\n", "\r", "\n"), ' ', $child->textContent);
                break;

            case 'tab':
                $text .= "\t";
                break;

            case 'br':
                if (in_array(strtolower(pg_office_attr($child, 'type')), array('', 'textwrapping'), true)) {
                    $text .= "\n";
                } else {
                    $out['lock'] = ($out['lock'] !== '') ? $out['lock'] : 'break';
                }
                break;

            case 'cr':
                $text .= "\n";
                break;

            case 'noBreakHyphen':
                $text .= "\u{2011}";
                break;

            case 'softHyphen':
                $text .= "\u{00AD}";
                break;

            case 'lastRenderedPageBreak':
                break;

            default:
                $out['lock'] = ($out['lock'] !== '') ? $out['lock'] : pg_office_docx_lock_reason($child->localName);
        }
    }

    $out['runs'][] = array('run' => $run, 'text' => $text);
    $out['text'] .= $text;
}

/**
 * Whether the text of a paragraph may be changed here, its text as a person
 * reads and types it, and the runs that hold it.
 *
 * Only a paragraph of text is changed: runs, links and the markers that sit
 * between runs (bookmarks, proofing marks, permission ranges). A paragraph
 * with tracked changes, a field (a page number, a table of contents, a
 * date), a comment, a footnote, a picture or an equation, a content control
 * or a page break is shown and left as it is, and so is one in a content
 * control, a text box or a cell hidden under merged cells.
 *
 * @param DOMElement $paragraph
 * @return array lock ('' when it may change; else the reason), text, runs ([run, text] in order)
 */
function pg_office_docx_paragraph_edit($paragraph)
{
    $out = array('lock' => pg_office_docx_place_lock($paragraph), 'text' => '', 'runs' => array());
    $markers = array('bookmarkStart', 'bookmarkEnd', 'proofErr', 'permStart', 'permEnd');

    if ($out['lock'] !== '') {
        return $out;
    }

    foreach ($paragraph->childNodes as $child) {
        if (!($child instanceof DOMElement)) {
            continue;
        }

        switch ($child->localName) {
            case 'pPr':
                // A paragraph mark inserted or deleted with tracking on, or
                // formatting changed so: the paragraph is part of a change
                // waiting for review.
                if (pg_office_docx_tracked_props($child)) {
                    $out['lock'] = ($out['lock'] !== '') ? $out['lock'] : 'tracked';
                }
                break;

            case 'r':
                pg_office_docx_run_edit($child, $out);
                break;

            case 'hyperlink':
                foreach ($child->childNodes as $inner) {
                    if (!($inner instanceof DOMElement)) {
                        continue;
                    }

                    if ($inner->localName === 'r') {
                        pg_office_docx_run_edit($inner, $out);
                    } elseif (!in_array($inner->localName, $markers, true)) {
                        $out['lock'] = ($out['lock'] !== '') ? $out['lock'] : pg_office_docx_lock_reason($inner->localName);
                    }
                }
                break;

            default:
                if (!in_array($child->localName, $markers, true)) {
                    $out['lock'] = ($out['lock'] !== '') ? $out['lock'] : pg_office_docx_lock_reason($child->localName);
                }
        }
    }

    return $out;
}

/**
 * Splits a text into the pieces a word-level comparison works on: words,
 * numbers, runs of white space, and every other character on its own.
 *
 * @param string $text
 * @return string[]
 */
function pg_office_text_tokens($text)
{
    if ($text === '') {
        return array();
    }

    preg_match_all('/[\p{L}\p{M}][\p{L}\p{M}\p{N}_]*|\p{N}+|\s+|./us', $text, $matches);

    return $matches[0];
}

/**
 * Where two texts differ, as changes to the first: [start, end, insert] in
 * characters of the old text, in order and not overlapping.
 *
 * The texts are compared as words (pg_office_text_tokens()): the common
 * beginning and end are set aside whole words at a time, so a word added
 * before one that starts with the same letters ("BIG" before "BOLD") goes
 * before that word, not into it and its formatting. What lies between is
 * compared word by word, so two separate changes come out as two and the
 * runs between them (with their formatting) are left alone. A middle too
 * long to compare word by word (the product of the two word counts above
 * $limit) is one change. Each change then gives back the letters its old
 * words and its new ones share at either end (pg_office_text_hunk_trim()),
 * so a letter added inside a word ("aple" to "apple") is only that letter
 * added, and the parts of the word in other runs keep their formatting.
 *
 * @param string $old
 * @param string $new
 * @param int    $limit
 * @return array[]
 */
function pg_office_text_hunks($old, $new, $limit = 250000)
{
    if ($old === $new) {
        return array();
    }

    $a = pg_office_text_tokens($old);
    $b = pg_office_text_tokens($new);
    $n = count($a);
    $m = count($b);
    $prefix = 0;

    while (($prefix < $n) && ($prefix < $m) && ($a[$prefix] === $b[$prefix])) {
        $prefix++;
    }

    $suffix = 0;

    while (($suffix < $n - $prefix) && ($suffix < $m - $prefix) && ($a[$n - 1 - $suffix] === $b[$m - 1 - $suffix])) {
        $suffix++;
    }

    $old_middle = array_slice($a, $prefix, $n - $prefix - $suffix);
    $new_middle = array_slice($b, $prefix, $m - $prefix - $suffix);
    $rows = count($old_middle);
    $columns = count($new_middle);

    // Positions are in characters of the old text.
    $prefix = mb_strlen(implode('', array_slice($a, 0, $prefix)), 'UTF-8');

    if (($rows * $columns) > $limit) {
        $hunk = pg_office_text_hunk_trim($old, array($prefix, $prefix + mb_strlen(implode('', $old_middle), 'UTF-8'), implode('', $new_middle)));

        return ($hunk === null) ? array() : array($hunk);
    }

    // The longest run of words both share, filled in from the end.
    $table = array_fill(0, $rows + 1, array_fill(0, $columns + 1, 0));

    for ($i = $rows - 1; $i >= 0; $i--) {
        for ($j = $columns - 1; $j >= 0; $j--) {
            $table[$i][$j] = ($old_middle[$i] === $new_middle[$j]) ? ($table[$i + 1][$j + 1] + 1) : max($table[$i + 1][$j], $table[$i][$j + 1]);
        }
    }

    $hunks = array();
    $position = $prefix;
    $i = 0;
    $j = 0;
    $open = null;

    while (($i < $rows) || ($j < $columns)) {
        if (($i < $rows) && ($j < $columns) && ($old_middle[$i] === $new_middle[$j])) {
            if ($open !== null) {
                $hunks[] = $open;
                $open = null;
            }

            $position += mb_strlen($old_middle[$i], 'UTF-8');
            $i++;
            $j++;
            continue;
        }

        if ($open === null) {
            $open = array($position, $position, '');
        }

        if (($j < $columns) && (($i >= $rows) || ($table[$i][$j + 1] >= $table[$i + 1][$j]))) {
            $open[2] .= $new_middle[$j];
            $j++;
        } else {
            $position += mb_strlen($old_middle[$i], 'UTF-8');
            $open[1] = $position;
            $i++;
        }
    }

    if ($open !== null) {
        $hunks[] = $open;
    }

    $trimmed = array();

    foreach ($hunks as $hunk) {
        $hunk = pg_office_text_hunk_trim($old, $hunk);

        if ($hunk !== null) {
            $trimmed[] = $hunk;
        }
    }

    return $trimmed;
}

/**
 * One change of pg_office_text_hunks() without the letters its old text and
 * its insert share: first at the start, then at the end (no more than what
 * is left of both after the start). The old range may shrink to nothing, so
 * a change inside a word becomes a plain insertion or removal there.
 *
 * @param string $old  the whole old text
 * @param array  $hunk [start, end, insert] in characters of $old
 * @return array|null the change; null when nothing is left of it
 */
function pg_office_text_hunk_trim($old, $hunk)
{
    $start = $hunk[0];
    $end = $hunk[1];

    if (($start === $end) || ($hunk[2] === '')) {
        return $hunk;
    }

    $before = preg_split('//u', mb_substr($old, $start, $end - $start, 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY);
    $after = preg_split('//u', $hunk[2], -1, PREG_SPLIT_NO_EMPTY);
    $old_length = count($before);
    $new_length = count($after);
    $lead = 0;

    while (($lead < $old_length) && ($lead < $new_length) && ($before[$lead] === $after[$lead])) {
        $lead++;
    }

    $trail = 0;

    while (($trail < $old_length - $lead) && ($trail < $new_length - $lead) && ($before[$old_length - 1 - $trail] === $after[$new_length - 1 - $trail])) {
        $trail++;
    }

    if (($lead + $trail === $old_length) && ($lead + $trail === $new_length)) {
        return null;
    }

    return array($start + $lead, $end - $trail, implode('', array_slice($after, $lead, $new_length - $lead - $trail)));
}

/**
 * Applies one change to the texts of a paragraph's runs: the characters from
 * $start to $end go, and $insert comes in where they were, in the run the
 * change starts in (or, for text only added, the run of the character before
 * it, whose formatting carries on as it does when typing; at the very start,
 * the first run with text). Text added right after a link goes into the run
 * after it, as a word processor types it, rather than into the link (runs
 * without text at the end of the link count as the link); when the link
 * ends the paragraph, or another link follows it directly, into a new run
 * after it, formatted like the paragraph mark without its character style
 * or hiding. Runs the change does not reach keep their text.
 *
 * @param array  $runs   [run, text] in order, the texts updated (a run may be added)
 * @param int    $start  in characters of the paragraph's text
 * @param int    $end
 * @param string $insert
 * @return bool false when there is no run to put added text in
 */
function pg_office_docx_apply_hunk(&$runs, $start, $end, $insert)
{
    $target = -1;
    $offset = 0;
    $first_with_text = -1;
    $keys = array_keys($runs);

    foreach ($keys as $place => $index) {
        $run = $runs[$index];
        $length = mb_strlen($run['text'], 'UTF-8');

        if (($first_with_text < 0) && ($length > 0)) {
            $first_with_text = $index;
        }

        if ($target < 0) {
            if ($start < $end) {
                if (($start >= $offset) && ($start < $offset + $length)) {
                    $target = $index;
                }
            } elseif (($start > 0) && ($start > $offset) && ($start <= $offset + $length)) {
                $target = $index;

                if (($start === $offset + $length) && pg_office_docx_in_link($run['run'])) {
                    $link = $run['run']->parentNode;
                    $after = $place + 1;

                    // Runs left without text at the end of the same link
                    // (only formatting, or a rendered page break) are still
                    // the link: the text goes past them.
                    while (isset($keys[$after]) && ($runs[$keys[$after]]['text'] === '') && ($runs[$keys[$after]]['run']->parentNode === $link)) {
                        $after++;
                    }

                    $next = isset($keys[$after]) ? $runs[$keys[$after]]['run'] : null;
                    $paragraph = $link->parentNode;

                    while (($paragraph instanceof DOMElement) && ($paragraph->localName !== 'p')) {
                        $paragraph = $paragraph->parentNode;
                    }

                    if ($next === null) {
                        if ($paragraph instanceof DOMElement) {
                            $runs[] = array('run' => pg_office_docx_new_run($paragraph, true), 'text' => '', 'changed' => true);
                            end($runs);
                            $target = key($runs);
                        }
                    } elseif (!pg_office_docx_in_link($next)) {
                        $target = $keys[$after];
                    } elseif (($next->parentNode !== $link) && ($paragraph instanceof DOMElement)) {
                        // Another link right after this one: a new run
                        // between the two, in neither.
                        array_splice($runs, $after, 0, array(array('run' => pg_office_docx_new_run($paragraph, true, $next->parentNode), 'text' => '', 'changed' => true)));
                        $target = $after;
                    }
                }

                // The runs are in order and the target holds text, so the
                // ones after it change nothing found here (and their keys
                // may have moved).
                break;
            }
        }

        $offset += $length;
    }

    if ($target < 0) {
        $target = ($first_with_text >= 0) ? $first_with_text : (empty($runs) ? -1 : 0);
    }

    if (($target < 0) && ($insert !== '')) {
        return false;
    }

    $offset = 0;

    foreach ($runs as $index => $run) {
        $length = mb_strlen($run['text'], 'UTF-8');
        $from = max(0, min($length, $start - $offset));
        $to = max(0, min($length, $end - $offset));
        $offset += $length;

        if (($from === $to) && ($index !== $target)) {
            continue;
        }

        $runs[$index]['text'] = mb_substr($run['text'], 0, $from, 'UTF-8') . (($index === $target) ? $insert : '') . mb_substr($run['text'], $to, null, 'UTF-8');
        $runs[$index]['changed'] = true;
    }

    return true;
}

/**
 * Whether a run is the text of a link.
 *
 * @param DOMElement $run
 * @return bool
 */
function pg_office_docx_in_link($run)
{
    return ($run->parentNode instanceof DOMElement) && ($run->parentNode->localName === 'hyperlink');
}

/**
 * Writes a text into a run, keeping its formatting (rPr): what it held
 * before goes, and the text comes in as text, tabs, line breaks and hyphens.
 *
 * @param DOMElement $run
 * @param string     $text
 */
function pg_office_docx_run_write($run, $text)
{
    $document = $run->ownerDocument;
    $namespace = (string) $run->namespaceURI;
    $prefix = ((string) $run->prefix !== '') ? $run->prefix . ':' : '';

    foreach (iterator_to_array($run->childNodes) as $child) {
        if (!($child instanceof DOMElement) || ($child->localName !== 'rPr')) {
            $run->removeChild($child);
        }
    }

    $buffer = '';

    $flush = function () use (&$buffer, $run, $document, $namespace, $prefix) {
        if ($buffer === '') {
            return;
        }

        $node = $document->createElementNS($namespace, $prefix . 't');

        // Spaces at either end, or several in a row, are dropped by a
        // reader unless the text says they belong to it.
        if ((trim($buffer) !== $buffer) || (strpos($buffer, '  ') !== false)) {
            $node->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
        }

        $node->appendChild($document->createTextNode($buffer));
        $run->appendChild($node);
        $buffer = '';
    };

    $marks = array("\t" => 'tab', "\n" => 'br', "\u{2011}" => 'noBreakHyphen', "\u{00AD}" => 'softHyphen');

    foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) as $character) {
        if (isset($marks[$character])) {
            $flush();
            $run->appendChild($document->createElementNS($namespace, $prefix . $marks[$character]));
        } else {
            $buffer .= $character;
        }
    }

    $flush();
}

/**
 * Gives a paragraph a new text, changing only the runs the change reaches.
 *
 * @param DOMElement $paragraph
 * @param array      $edit  pg_office_docx_paragraph_edit() of it (editable)
 * @param string     $text  the new text
 * @param int        $limit how much word-by-word comparison it may take (pg_office_text_hunks())
 * @return bool
 */
function pg_office_docx_paragraph_write($paragraph, $edit, $text, $limit = 250000)
{
    $runs = $edit['runs'];
    $hunks = pg_office_text_hunks($edit['text'], $text, $limit);

    // From the end backwards, so the positions of the earlier changes hold.
    foreach (array_reverse($hunks) as $hunk) {
        if (!pg_office_docx_apply_hunk($runs, $hunk[0], $hunk[1], $hunk[2])) {
            // A paragraph with no run at all: one is made, formatted like the
            // paragraph mark.
            $runs[] = array('run' => pg_office_docx_new_run($paragraph), 'text' => $hunk[2], 'changed' => true);
        }
    }

    foreach ($runs as $run) {
        if (empty($run['changed'])) {
            continue;
        }

        if ($run['text'] === '') {
            $run['run']->parentNode->removeChild($run['run']);
            continue;
        }

        pg_office_docx_run_write($run['run'], $run['text']);
    }

    return true;
}

/**
 * A new, empty run in a paragraph, with the formatting of the paragraph
 * mark: for a paragraph that has no run, or text typed after a link that
 * ends it or that another link follows.
 *
 * After a link the mark often carries the link's character style (Word
 * gives the mark the formatting of the text before it), and a style
 * separator's mark is hidden; $plain leaves the style and the hiding out,
 * so the text typed there neither looks like a link nor disappears.
 *
 * @param DOMElement      $paragraph
 * @param bool            $plain  without w:rStyle, w:vanish and w:specVanish
 * @param DOMElement|null $before a child of the paragraph the run goes before; null for the end
 * @return DOMElement
 */
function pg_office_docx_new_run($paragraph, $plain = false, $before = null)
{
    $document = $paragraph->ownerDocument;
    $namespace = (string) $paragraph->namespaceURI;
    $prefix = ((string) $paragraph->prefix !== '') ? $paragraph->prefix . ':' : '';
    $run = $document->createElementNS($namespace, $prefix . 'r');

    foreach ($paragraph->childNodes as $child) {
        if (($child instanceof DOMElement) && ($child->localName === 'pPr')) {
            foreach ($child->childNodes as $property) {
                if (($property instanceof DOMElement) && ($property->localName === 'rPr')) {
                    $copy = $property->cloneNode(true);

                    if ($plain) {
                        foreach (iterator_to_array($copy->childNodes) as $setting) {
                            if (($setting instanceof DOMElement) && in_array($setting->localName, array('rStyle', 'vanish', 'specVanish'), true)) {
                                $copy->removeChild($setting);
                            }
                        }
                    }

                    if (!$plain || $copy->hasChildNodes()) {
                        $run->appendChild($copy);
                    }
                }
            }
        }
    }

    if ($before instanceof DOMElement) {
        $paragraph->insertBefore($run, $before);
    } else {
        $paragraph->appendChild($run);
    }

    return $run;
}

/**
 * What the document's settings say against an edit here: protection the
 * author switched on (read only, comments only, forms only, tracked changes
 * only, or a password to change it), or changes being tracked, which an
 * edit here would not record.
 *
 * @param ZipArchive $zip
 * @return string '' when nothing, protected or tracking; large or unusual when the settings could not be read
 *                whole, so whether the document is protected is not known
 */
function pg_office_docx_restriction($zip)
{
    $part = 'word/settings.xml';

    foreach (pg_office_rels($zip, 'word/_rels/document.xml.rels', $refused) as $relationship) {
        if (!$relationship['external'] && ($relationship['type'] === 'settings')) {
            $part = pg_office_part_name('word/', $relationship['target']);
        }
    }

    $settings = null;

    if ($refused === '') {
        $settings = pg_office_xml($zip, $part, $status);
        pg_office_refuse($refused, $status);
    }

    if ($refused !== '') {
        return ($refused === 'large') ? 'large' : 'unusual';
    }

    if ($settings === null) {
        return '';
    }

    $on = function ($value) {
        return !in_array(strtolower((string) $value), array('0', 'false', 'off'), true);
    };

    foreach ($settings->getElementsByTagNameNS('*', 'writeProtection') as $protection) {
        return 'protected';
    }

    foreach ($settings->getElementsByTagNameNS('*', 'documentProtection') as $protection) {
        $enforced = pg_office_attr($protection, 'enforcement');

        if (($enforced !== '') && $on($enforced) && !in_array(strtolower(pg_office_attr($protection, 'edit')), array('', 'none'), true)) {
            return 'protected';
        }
    }

    foreach ($settings->getElementsByTagNameNS('*', 'trackRevisions') as $tracking) {
        if ($on(pg_office_attr($tracking, 'val'))) {
            return 'tracking';
        }
    }

    return '';
}

/**
 * Whether a document may be edited here at all, and why not: the package
 * signed, protected, tracking changes, its main part too large, or written
 * in a way no word processor writes (not UTF-8, a DOCTYPE).
 *
 * @param ZipArchive $zip
 * @return string '' when it may; signed, protected, tracking, large or unusual
 */
function pg_office_docx_edit_refusal($zip)
{
    if (pg_office_signed($zip)) {
        return 'signed';
    }

    $restriction = pg_office_docx_restriction($zip);

    if ($restriction !== '') {
        return $restriction;
    }

    $stat = $zip->statName('word/document.xml');

    if (($stat === false) || ((int) $stat['size'] > PG_OFFICE_EDIT_MAX_DOCUMENT)) {
        return 'large';
    }

    // The declaration and a DOCTYPE stand before the first element.
    $head = (string) $zip->getFromName('word/document.xml', 1024);

    if (!pg_office_xlsx_utf8_part($head) || (stripos($head, '<!DOCTYPE') !== false)) {
        return 'unusual';
    }

    return '';
}

/**
 * The text, format, kind and alignment one entry of a save asks for, checked.
 *
 * @param array $change an entry of pg_office_docx_save()'s changes
 * @param bool  $added  whether it adds a paragraph, whose text is '' when not given
 * @return array|string text, format, kind, align (each null when not asked); or the refusal's code
 */
function pg_office_docx_change_parts($change, $added)
{
    $format = null;

    if (isset($change['format'])) {
        $format = pg_office_docx_format_request($change['format']);

        if ($format === null) {
            return 'none';
        }
    }

    $kind = null;

    if (isset($change['kind'])) {
        $kind = pg_office_docx_kind_request($change['kind']);

        if ($kind === null) {
            return 'none';
        }
    }

    $align = null;

    if (isset($change['align'])) {
        $align = pg_office_docx_align_request($change['align']);

        if ($align === null) {
            return 'none';
        }
    }

    $text = null;

    if ($added || (($format === null) && ($kind === null) && ($align === null)) || isset($change['text'])) {
        $text = pg_office_xlsx_clean_text(isset($change['text']) ? $change['text'] : '');

        if ($text === null) {
            return 'text';
        }

        if (mb_strlen($text, 'UTF-8') > PG_OFFICE_EDIT_MAX_PARAGRAPH) {
            return 'long';
        }
    }

    return array('text' => $text, 'format' => $format, 'kind' => $kind, 'align' => $align);
}

/**
 * Writes changed paragraph texts into a document on disk.
 *
 * @param string $path      the document
 * @param array  $changes   list of [p => the paragraph's position (pg_office_docx_paragraphs()), text => the new text,
 *                          format => stretches to make bold, italic or underlined (pg_office_docx_format_request()),
 *                          kind => normal, heading1 to heading3, bullet or number (pg_office_docx_kind_request()),
 *                          align => start, center, end or justify (pg_office_docx_align_request())];
 *                          text, format, kind or align may be left out when another is there. [p, delete => true] deletes
 *                          the paragraph; [after => a paragraph's position, text, format, kind] adds one after it
 *                          (includes/fn/office_docx_paragraphs.php), several after the same one in the order listed, with an align too;
 *                          [after, table => [rows, columns, cells]] adds a table after it, and [cell => a paragraph's position,
 *                          table => an action, cells] puts a row or column in or deletes one, or the table, where that paragraph
 *                          is in a table (includes/fn/office_docx_table.php); [after, picture => [data => base64, name]]
 *                          puts a picture in after it as a paragraph of its own (includes/fn/office_docx_picture.php)
 * @param string $version   what the person opened (pg_office_version())
 * @param string $directory where the new package is built; data/temp when ''
 * @return array ok, code, error, size, version, changed
 */
function pg_office_docx_save($path, $changes, $version, $directory = '')
{
    $fail = function ($code, $paragraph = '') {
        return array('ok' => false, 'code' => $code, 'error' => pg_office_docx_edit_message($code, $paragraph), 'size' => 0, 'version' => '', 'changed' => 0);
    };

    if (!pg_office_ready()) {
        return $fail('ready');
    }

    if (!is_array($changes) || empty($changes)) {
        return $fail('none');
    }

    if (count($changes) > PG_OFFICE_EDIT_MAX_PARAGRAPHS) {
        return $fail('many');
    }

    // A paragraph named twice takes the last change. A change holds a new
    // text, a format change of stretches of the text (written after the
    // text, counted in it: includes/fn/office_docx_format.php), a kind
    // (includes/fn/office_docx_kind.php), an alignment, or any of them
    // together.
    $wanted = array();
    $added = array();
    $tables = array();
    $picture_bytes = 0;

    // Every entry is a paragraph against the limit, and so is each
    // paragraph a table entry puts in a cell.
    $paragraph_count = count($changes);

    foreach ($changes as $change) {
        // A row or column put in or deleted, or a table deleted, in the
        // table a paragraph is in (includes/fn/office_docx_table.php).
        if (is_array($change) && !isset($change['p']) && !isset($change['after']) && isset($change['cell'], $change['table'])) {
            $item = pg_office_docx_table_change_request($change, $paragraph_count);

            if (is_string($item)) {
                return $fail($item);
            }

            $tables[] = $item;
            continue;
        }

        // A paragraph or a table added after another paragraph, named by
        // the other's position.
        if (is_array($change) && !isset($change['p']) && isset($change['after'])) {
            if (!is_scalar($change['after']) || !ctype_digit((string) $change['after'])) {
                return $fail('none');
            }

            // A picture, as a paragraph of its own
            // (includes/fn/office_docx_picture.php); a save's pictures
            // together stay within what the preview shows.
            if (isset($change['picture'])) {
                $picture = pg_office_docx_picture_request($change['picture']);

                if (is_string($picture)) {
                    return $fail($picture);
                }

                $picture_bytes += strlen($picture['bytes']);

                if ($picture_bytes > PG_OFFICE_MAX_IMAGES) {
                    return $fail('picture_room');
                }

                $added[] = array('after' => (int) $change['after'], 'picture' => $picture);
                continue;
            }

            if (isset($change['table'])) {
                $table = pg_office_docx_table_request($change['table'], $paragraph_count);

                if (is_string($table)) {
                    return $fail($table);
                }

                $added[] = array('after' => (int) $change['after'], 'table' => $table);
                continue;
            }

            $item = pg_office_docx_change_parts($change, true);

            if (is_string($item)) {
                return $fail($item);
            }

            $added[] = array('after' => (int) $change['after']) + $item;
            continue;
        }

        if (!is_array($change) || !isset($change['p']) || !is_scalar($change['p']) || !ctype_digit((string) $change['p'])) {
            return $fail('none');
        }

        if (!empty($change['delete'])) {
            $wanted[(int) $change['p']] = array('text' => null, 'format' => null, 'kind' => null, 'align' => null, 'delete' => true);
            continue;
        }

        $item = pg_office_docx_change_parts($change, false);

        if (is_string($item)) {
            return $fail($item);
        }

        $wanted[(int) $change['p']] = $item + array('delete' => false);
    }

    $directory = ($directory !== '') ? $directory : pg_office_edit_temp_directory();

    if (!is_dir($directory)) {
        @mkdir($directory, 0755, true);
    }

    $lock = pg_office_edit_lock($path, $directory);

    if ($lock === null) {
        return $fail('busy');
    }

    $result = pg_office_save_package($path, (string) $version, $directory, $fail, function ($zip, $spool) use ($wanted, $added, $tables, $fail) {
        return pg_office_docx_save_parts($zip, $wanted, $fail, $spool, $added, $tables);
    });

    pg_office_edit_unlock($lock);

    return $result;
}

/**
 * Works out the main part of a document with the changed paragraphs written
 * in, and writes it to a file.
 *
 * @param ZipArchive $zip
 * @param array      $wanted paragraph position => [text => the new text or null, format => stretches or null, kind => a kind or null,
 *                           align => an alignment or null, delete => true to delete it]
 * @param callable   $fail
 * @param callable   $spool  writes a part to a file (pg_office_save_package())
 * @param array      $added  paragraphs to add: list of [after => a position, text, format, kind, align], of
 *                           [after, table => pg_office_docx_table_request()], or of [after, picture => pg_office_docx_picture_request()]
 * @param array      $tables changes to tables: list of pg_office_docx_table_change_request()
 * @return array ok, parts (part name => file), changed; or a refusal
 */
function pg_office_docx_save_parts($zip, $wanted, $fail, $spool, $added = array(), $tables = array())
{
    $refusal = pg_office_docx_edit_refusal($zip);

    if ($refusal !== '') {
        return $fail($refusal);
    }

    $xml = pg_zip_entry_contents($zip, 'word/document.xml', PG_OFFICE_EDIT_MAX_DOCUMENT, $unread);

    if (($xml === null) || !pg_office_xlsx_utf8_part(substr($xml, 0, 200)) || (stripos($xml, '<!DOCTYPE') !== false)) {
        return $fail(($unread === 'large') ? 'large' : 'unusual');
    }

    // Read without dropping blank text: a space between two runs is text.
    $document = new DOMDocument('1.0', 'UTF-8');
    $previous = libxml_use_internal_errors(true);
    $loaded = $document->loadXML($xml, LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    unset($xml);

    if (!$loaded) {
        return $fail('unusual');
    }

    // A body with no paragraph has the one the preview offered
    // (pg_office_docx_first_paragraph()), written only with the change.
    pg_office_docx_first_paragraph($document);

    $paragraphs = pg_office_docx_paragraphs($document);
    $changed = array();

    // A link leaving the document and a picture are relationships of the
    // main part: read when a format asks for a link or a picture is put in
    // (includes/fn/office_docx_link.php, office_docx_picture.php).
    $links = null;
    $items = array_values($wanted);
    $pictures = null;

    // The paragraphs asked for in new cells hold formats too.
    foreach (array_merge($added, $tables) as $change) {
        if (isset($change['picture'])) {
            $pictures = ($pictures === null) ? pg_office_docx_picture_context($zip, $document) : $pictures;
            continue;
        }

        if (!isset($change['table']) && !isset($change['action'])) {
            $items[] = $change;
            continue;
        }

        $rows = isset($change['table']) ? $change['table']['cells'] : array((array) $change['cells']);

        foreach ($rows as $row) {
            foreach ($row as $cell) {
                $items = array_merge($items, $cell);
            }
        }
    }

    $rels_wanted = ($pictures !== null);

    foreach ($items as $change) {
        foreach ((array) $change['format'] as $range) {
            $rels_wanted = $rels_wanted || (is_array($range[2]) && array_key_exists('link', $range[2]));
        }
    }

    if ($rels_wanted) {
        $rels = pg_zip_entry_contents($zip, 'word/_rels/document.xml.rels', PG_OFFICE_EDIT_MAX_DOCUMENT, $unread_rels);
        $links = (($rels === null) && ($unread_rels !== 'missing')) ? null
            : pg_office_docx_link_context($rels, $document->documentElement->namespaceURI === 'http://purl.oclc.org/ooxml/wordprocessingml/main');

        if ($links === null) {
            return $fail('unusual');
        }

        // Remove link finds the link character styles by their built-in
        // name, as their ids are written in the document's language.
        $links['styles'] = pg_office_docx_link_style_ids(pg_office_xml($zip, 'word/styles.xml', $styles_status));
    }

    // Every paragraph is checked before any is written.
    $edits = array();

    foreach ($wanted as $position => $change) {
        if (!isset($paragraphs[$position])) {
            return $fail('missing', (string) ($position + 1));
        }

        // A paragraph to delete is checked when it is deleted, below.
        if (!empty($change['delete'])) {
            continue;
        }

        $edit = pg_office_docx_paragraph_edit($paragraphs[$position]);

        if ($edit['lock'] !== '') {
            return $fail('locked', (string) ($position + 1));
        }

        if (($change['text'] !== null) && ($edit['text'] !== $change['text'])) {
            $edits[$position] = $edit;
        }
    }

    // Comparing word by word costs the product of the two texts' word
    // counts. One save shares a fixed amount of it; a paragraph past that
    // is written as a single change: the same text, fewer runs left alone.
    $budget = 2000000;

    foreach ($edits as $position => $edit) {
        $text = $wanted[$position]['text'];
        $cost = min(250000, count(pg_office_text_tokens($edit['text'])) * count(pg_office_text_tokens($text)));
        $limit = ($cost <= $budget) ? 250000 : 0;
        $budget -= ($cost <= $budget) ? $cost : 0;

        pg_office_docx_paragraph_write($paragraphs[$position], $edit, $text, $limit);
        $changed[pg_office_object_key($paragraphs[$position])] = true;
    }

    // Formats go on the texts as they now stand.
    foreach ($wanted as $position => $change) {
        if ($change['format'] === null) {
            continue;
        }

        $code = pg_office_docx_paragraph_format($paragraphs[$position], $change['format'], $links);

        if ($code !== '') {
            return $fail($code, (string) ($position + 1));
        }

        $changed[pg_office_object_key($paragraphs[$position])] = true;
    }

    // Alignments (includes/fn/office_docx_format.php).
    foreach ($wanted as $position => $change) {
        if (empty($change['delete']) && ($change['align'] !== null) && pg_office_docx_paragraph_align_set($paragraphs[$position], $change['align'])) {
            $changed[pg_office_object_key($paragraphs[$position])] = true;
        }
    }

    // Paragraphs added, with their own text, format, kind and alignment; then those
    // deleted, each refused when it may not go
    // (includes/fn/office_docx_paragraphs.php).
    $kinds = array();
    $deletes = array();

    foreach ($wanted as $position => $change) {
        if (!empty($change['delete'])) {
            $deletes[] = $position;
        } elseif ($change['kind'] !== null) {
            $kinds[] = array($paragraphs[$position], $change['kind']);
        }
    }

    if (!empty($added)) {
        // A new table takes the document's table style when it has one.
        $style = null;

        foreach ($added as $index => $item) {
            if (isset($item['table'])) {
                $style = ($style === null) ? pg_office_docx_table_style($zip, $document) : $style;
                $added[$index]['style'] = $style;
            }
        }

        $result = pg_office_docx_paragraphs_add($paragraphs, $added, $kinds, $links, $pictures, $deletes);

        if (!$result['ok']) {
            return $fail($result['code'], $result['paragraph']);
        }

        foreach ($result['added'] as $index => $paragraph) {
            $changed[pg_office_object_key($paragraph)] = true;
        }
    }

    // Rows and columns put in and deleted, tables deleted
    // (includes/fn/office_docx_table.php).
    if (!empty($tables)) {
        $result = pg_office_docx_tables_change($paragraphs, $tables, $kinds, $links);

        if (!$result['ok']) {
            return $fail($result['code'], $result['paragraph']);
        }

        // Each change counted once, under a name of its own.
        for ($index = 0; $index < $result['changed']; $index++) {
            $changed['table:' . $index] = true;
        }
    }

    if (!empty($deletes)) {
        $result = pg_office_docx_paragraphs_delete($paragraphs, $deletes);

        if (!$result['ok']) {
            return $fail($result['code'], $result['paragraph']);
        }

        foreach ($deletes as $position) {
            $changed[pg_office_object_key($paragraphs[$position])] = true;
        }
    }

    // Kinds, in the order the paragraphs now read, so a list the one
    // before was just made into is the one a paragraph joins.
    $parts = array();
    $types = null;

    if (!empty($kinds)) {
        $order = new SplObjectStorage();

        foreach (pg_office_docx_paragraphs($document) as $index => $paragraph) {
            $order[$paragraph] = $index;
        }

        // A paragraph gone with a deleted row or table keeps no kind.
        $kinds = array_values(array_filter($kinds, function ($item) use ($order) {
            return isset($order[$item[0]]);
        }));

        usort($kinds, function ($a, $b) use ($order) {
            return $order[$a[0]] - $order[$b[0]];
        });

        $context = pg_office_docx_kind_context($zip, $document);

        if (!is_array($context)) {
            return $fail($context);
        }

        foreach ($kinds as $index => $item) {
            if (pg_office_docx_paragraph_kind($context, $item[0], $item[1])) {
                $changed[pg_office_object_key($item[0])] = true;
            }
        }

        $texts = pg_office_docx_kind_parts($zip, $context, $links);

        if ($texts === null) {
            return $fail('kind_unusual');
        }

        // A picture's content type goes into these, not the package's.
        $types = isset($texts['[Content_Types].xml']) ? $texts['[Content_Types].xml'] : null;

        foreach ($texts as $name => $text) {
            $file = $spool($text);

            if ($file === null) {
                return $fail('save');
            }

            $parts[$name] = $file;
        }
    }

    // Each picture put in, and the content types when an extension had
    // none (includes/fn/office_docx_picture.php).
    if ($pictures !== null) {
        $media = pg_office_docx_picture_parts($zip, $pictures, $types);

        if ($media === null) {
            return $fail('unusual');
        }

        foreach ($media as $name => $bytes) {
            $file = $spool($bytes);

            if ($file === null) {
                return $fail('save');
            }

            $parts[$name] = $file;
        }
    }

    $rels = pg_office_docx_link_rels_xml($links);

    if ($rels !== null) {
        $file = $spool($rels);

        if ($file === null) {
            return $fail('save');
        }

        $parts['word/_rels/document.xml.rels'] = $file;
    }

    $xml = $document->saveXML();
    unset($document, $paragraphs, $edits);

    if (!is_string($xml) || !pg_office_xml_well_formed($xml)) {
        return $fail('save');
    }

    $file = $spool($xml);

    if ($file === null) {
        return $fail('save');
    }

    return array('ok' => true, 'parts' => array('word/document.xml' => $file) + $parts, 'changed' => count($changed));
}

/**
 * The message for a refused document save, by its reason.
 *
 * @param string $code
 * @param string $paragraph the paragraph concerned, counted from 1
 * @return string
 */
function pg_office_docx_edit_message($code, $paragraph = '')
{
    switch ($code) {
        case 'ready':
            return lang('This server cannot change documents (the PHP zip or xml extension is missing).');
        case 'signed':
            return lang('The file is digitally signed, so its text is not changed here.');
        case 'protected':
            return lang('The document is protected against changes.');
        case 'tracking':
            return lang('Track Changes is on for this document. Change it in a word processor, so that the changes are tracked.');
        case 'large':
            return lang('This document is too large to change here.');
        case 'many':
            return lang(array('string' => 'Too many paragraphs were changed at once. Save at most {var:1} paragraphs at a time.', 'vars' => array(PG_OFFICE_EDIT_MAX_PARAGRAPHS)));
        case 'long':
            return lang('A paragraph is too long to be saved here.');
        case 'text':
            return lang('The text of a paragraph could not be read.');
        case 'locked':
            return lang(array('string' => 'Paragraph {var:1} holds more than text and cannot be changed here.', 'vars' => array($paragraph)));
        case 'missing':
            return lang(array('string' => 'Paragraph {var:1} is not in the file.', 'vars' => array($paragraph)));
        case 'kind_unusual':
            return lang('The styles or the list numbering of this document cannot be changed here, so its paragraph styles stay as they are.');
        case 'format_range':
            return lang(array('string' => 'The text to format is not in paragraph {var:1} any more. Open the file again.', 'vars' => array($paragraph)));
        case 'delete_picture':
            return lang(array('string' => 'Paragraph {var:1} holds a drawing, a text box or an embedded object, so it is not deleted here.', 'vars' => array($paragraph)));
        case 'delete_section':
            return lang(array('string' => 'Paragraph {var:1} ends a section of the document, which holds its page layout, so it is not deleted here.', 'vars' => array($paragraph)));
        case 'delete_cell':
            return lang(array('string' => 'Paragraph {var:1} is the last paragraph of a table cell, which cannot be left without one, so it is not deleted.', 'vars' => array($paragraph)));
        case 'delete_last':
            return lang(array('string' => 'Paragraph {var:1} is the last paragraph of the document, so it is not deleted. Its text can be emptied.', 'vars' => array($paragraph)));
        case 'delete_tables':
            return lang(array('string' => 'Paragraph {var:1} is the only paragraph between two tables, which would otherwise be read as one table, so it is not deleted.', 'vars' => array($paragraph)));
        case 'delete_bookmark':
            return lang(array('string' => 'Paragraph {var:1} holds one end of a bookmark that reaches into other paragraphs, so it is not deleted here.', 'vars' => array($paragraph)));
        case 'add_locked':
            return lang(array('string' => 'No paragraph can be added after paragraph {var:1} here: it is in a content control, a text box, a merged cell or a tracked change.', 'vars' => array($paragraph)));
        case 'table_size':
            return lang(array('string' => 'A new table has 1 to {var:1} rows and 1 to {var:2} columns.', 'vars' => array(PG_OFFICE_DOCX_TABLE_MAX_ROWS, PG_OFFICE_DOCX_TABLE_MAX_COLUMNS)));
        case 'table_wide':
            return lang(array('string' => 'A table has at most {var:1} columns.', 'vars' => array(PG_OFFICE_DOCX_TABLE_WIDEST)));
        case 'table_missing':
            return lang(array('string' => 'Paragraph {var:1} is not in a table.', 'vars' => array($paragraph)));
        case 'table_merged':
            return lang(array('string' => 'The table of paragraph {var:1} has merged or uneven cells, so its rows and columns are not changed here.', 'vars' => array($paragraph)));
        case 'table_locked':
            return lang(array('string' => 'The table of paragraph {var:1} is in a content control or holds tracked changes, so it is not changed here.', 'vars' => array($paragraph)));
        case 'table_delete':
            return lang(array('string' => 'What would be deleted at paragraph {var:1} holds a picture, a field, a comment, a note, a content control or one end of a bookmark, so it is not deleted here.', 'vars' => array($paragraph)));
        case 'picture_type':
            return lang('A picture is put in here as a PNG, JPEG or GIF file.');
        case 'picture_large':
            return lang(array('string' => 'A picture put in here is at most {var:1} MB.', 'vars' => array(PG_OFFICE_MAX_IMAGE / 1048576)));
        case 'picture_room':
            return lang(array('string' => 'The pictures of this document would come to more than {var:1} MB together, more than can be shown here, so the picture is not put in.', 'vars' => array(PG_OFFICE_MAX_IMAGES / 1048576)));
        case 'unusual':
            return lang('This document cannot be changed here.');
    }

    return pg_office_edit_message($code);
}
