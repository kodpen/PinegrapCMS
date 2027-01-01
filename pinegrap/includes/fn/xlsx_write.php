<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A one-sheet Excel workbook written from rows, without a library.
 *
 * A .xlsx is a zip of XML parts. The writer builds the few parts a reader
 * needs - the workbook, one worksheet, a style sheet with a bold heading
 * and two date formats - and puts every cell inline, so no shared strings
 * table has to be kept in step. A value decides its cell: an int or a float
 * is a number, array('date' => 'Y-m-d', 'Y-m-d H:i' or 'Y-m-d H:i:s') is a
 * date the spreadsheet can sort and sum, array('money' => 12.5) is a number
 * shown with two decimals, anything else is text.
 *
 * The ERP export (includes/erp/export.php), the workflow table download
 * (workspace_wtables.php) and the panel lists' Export to Excel
 * (includes/fn/list_excel.php) write through it. A workbook of several
 * sheets of typed cells, as the sheet reader gives them, is written by
 * pg_xlsx_write_book(): an .xls saved as a copy in .xlsx. Reading a workbook is the
 * business of includes/fn/office.php.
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
 * The column letters of a zero-based index: 0 => A, 26 => AA.
 *
 * @param int $index
 * @return string
 */
function pg_xlsx_column_letter($index)
{
    $letters = '';

    for ($number = $index + 1; $number > 0; $number = (int) (($number - 1) / 26)) {
        $letters = chr(65 + (($number - 1) % 26)) . $letters;
    }

    return $letters;
}

/**
 * Text as UTF-8 an XML part takes: bytes that are no UTF-8 (a value cut
 * inside a letter, an old Latin-1 row) become U+FFFD, and the characters
 * XML 1.0 has no place for are dropped - the control characters but tab,
 * line feed and carriage return, and the non-characters U+FFFE and U+FFFF.
 * Any of them made the part not well formed and Excel refuse the workbook.
 *
 * @param string $value
 * @return string
 */
function pg_xlsx_clean_text($value)
{
    $value = (string) $value;

    // Nearly every value: UTF-8 with nothing to drop.
    if (preg_match('/^[\x20-\x{FFFD}\x{10000}-\x{10FFFF}\t\n\r]*+$/Du', $value) === 1) {
        return $value;
    }

    if (preg_match('//u', $value) !== 1) {
        $substitute = mb_substitute_character();
        mb_substitute_character(0xFFFD);
        $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
        mb_substitute_character($substitute);
    }

    return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]|\x{FFFE}|\x{FFFF}/u', '', $value);
}

/**
 * One value as XML text (pg_xlsx_clean_text()). Control characters are
 * dropped: legal in a CSV, fatal to a workbook.
 *
 * @param string $value
 * @return string
 */
function pg_xlsx_xml($value)
{
    return str_replace(array('&', '<', '>', '"'), array('&amp;', '&lt;', '&gt;', '&quot;'), pg_xlsx_clean_text($value));
}

/**
 * A text cell's value as XML text: at most the 32,767 characters Excel holds
 * in a cell, counted before escaping. A longer text made Excel repair the
 * workbook and drop the cell.
 *
 * @param string $value
 * @return string
 */
function pg_xlsx_cell_xml($value)
{
    $value = pg_xlsx_clean_text($value);

    if (mb_strlen($value, 'UTF-8') > 32767) {
        $value = mb_substr($value, 0, 32767, 'UTF-8');
    }

    return pg_xlsx_xml($value);
}

/**
 * A date (Y-m-d) or a date and time (Y-m-d H:i, Y-m-d H:i:s) as the
 * spreadsheet's serial number: days since 1899-12-30, the time as the
 * fraction of a day. Excel counts a 29 February 1900 that never was, so its
 * days before 1 March 1900 are one less (1900-01-01 is day 1), and it has no
 * number for a day before 1900: the cell then holds the date as text.
 *
 * @param string $value
 * @return float|int|null null when it is no such date, or one before 1900
 */
function pg_xlsx_date_serial($value)
{
    $value = (string) $value;

    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})(?: (\d{2}):(\d{2})(?::(\d{2}))?)?$/', $value, $parts) || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) || ((int) $parts[1] < 1900)) {
        return null;
    }

    $epoch = new DateTime('1899-12-30', new DateTimeZone('UTC'));
    $day = new DateTime($parts[1] . '-' . $parts[2] . '-' . $parts[3], new DateTimeZone('UTC'));
    $days = (int) $epoch->diff($day)->days;

    if ($days < 61) {
        $days--;
    }

    if (!isset($parts[4])) {
        return $days;
    }

    $minutes = ((int) $parts[4] * 60) + (int) $parts[5];

    if (isset($parts[6]) && ((int) $parts[6] > 0)) {
        return round($days + ((($minutes * 60) + (int) $parts[6]) / 86400), 10);
    }

    return ($minutes > 0) ? round($days + ($minutes / 1440), 10) : $days;
}

/**
 * A date (pg_xlsx_date_serial()) as a cell of pg_xlsx_write_book(): a date
 * cell, with its time when the value has one, or the value as text when the
 * spreadsheet has no number for it; null for no date ('', 0000-00-00). The
 * day is counted as the sheet reader counts it (pg_sheet_excel_serial()).
 *
 * @param string $value
 * @return array|null
 */
function pg_xlsx_date_cell($value)
{
    $value = (string) $value;

    if (($value === '') || (strpos($value, '0000-00-00') === 0)) {
        return null;
    }

    $serial = pg_xlsx_date_serial($value);

    if ($serial === null) {
        return array('t' => 's', 'v' => $value);
    }

    $cell = array('t' => 'd', 'v' => pg_sheet_excel_serial(pg_xlsx_number_text($serial)));

    if (strlen($value) > 10) {
        $cell['f'] = 'datetime';
    }

    return $cell;
}

/**
 * NAN, INF or -INF as text, spelled out: PHP 8.5 warns when it casts NAN to a
 * string.
 *
 * @param float $value
 * @return string
 */
function pg_xlsx_not_finite_text($value)
{
    if (is_nan($value)) {
        return 'NAN';
    }

    return ($value > 0) ? 'INF' : '-INF';
}

/**
 * The <row> elements for a block of rows: numbers as numeric cells, dates
 * (array('date' => …)) as dated numeric cells, money (array('money' => …))
 * as numeric cells with two decimals, everything else as inline text. Empty
 * values leave the cell out.
 *
 * @param array $rows
 * @param int   $first_row  Row number of the first row
 * @param int   $style      Cell style index for text and numbers, 0 for the workbook default
 * @return string
 */
function pg_xlsx_sheet_rows($rows, $first_row, $style = 0)
{
    $xml = '';
    $number = $first_row - 1;
    $style_attribute = ($style > 0) ? (' s="' . (int) $style . '"') : '';

    foreach ($rows as $row) {
        $number++;
        $xml .= '<row r="' . $number . '">';

        foreach (array_values($row) as $index => $value) {
            if (($value === '') || ($value === null)) {
                continue;
            }

            $reference = pg_xlsx_column_letter($index) . $number;

            // NAN or INF has no number form: <v>nan</v> made Excel repair
            // the workbook. It is written as the text PHP gives it.
            if (is_array($value) && isset($value['money']) && is_float($value['money']) && !is_finite($value['money'])) {
                $value = pg_xlsx_not_finite_text($value['money']);
            } elseif (is_float($value) && !is_finite($value)) {
                $value = pg_xlsx_not_finite_text($value);
            }

            if (is_array($value) && isset($value['money']) && is_numeric($value['money'])) {
                // Style 4 is the money format (pg_xlsx_write_plain()).
                $xml .= '<c r="' . $reference . '" s="4"><v>' . rtrim(rtrim(number_format((float) $value['money'], 6, '.', ''), '0'), '.') . '</v></c>';
                continue;
            }

            if (is_array($value)) {
                $serial = isset($value['date']) ? pg_xlsx_date_serial($value['date']) : null;

                if ($serial === null) {
                    $value = isset($value['date']) ? (string) $value['date'] : '';

                    if ($value === '') {
                        continue;
                    }
                } else {
                    // Style 2 is a date, 3 a date and time (pg_xlsx_write_plain()).
                    $xml .= '<c r="' . $reference . '" s="' . ((strlen((string) $value['date']) > 10) ? 3 : 2) . '"><v>' . (is_float($serial) ? rtrim(rtrim(number_format($serial, 10, '.', ''), '0'), '.') : (string) $serial) . '</v></c>';
                    continue;
                }
            }

            if (is_int($value) || is_float($value)) {
                $xml .= '<c r="' . $reference . '"' . $style_attribute . '><v>' . pg_xlsx_xml(is_float($value) ? rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.') : (string) $value) . '</v></c>';
            } else {
                $xml .= '<c r="' . $reference . '"' . $style_attribute . ' t="inlineStr"><is><t xml:space="preserve">' . pg_xlsx_cell_xml($value) . '</t></is></c>';
            }
        }

        $xml .= '</row>';
    }

    return $xml;
}

/**
 * How wide a column has to be for a number or a date to be read: one that
 * does not fit is shown as a row of # signs. 0 for text, which is only cut
 * or runs on, and for an empty cell. Pure.
 *
 * @param mixed  $value
 * @param string $kind  'money' (two decimals), 'date', 'datetime' or 'number'
 * @return int characters, the cell's own margin included
 */
function pg_xlsx_value_width($value, $kind)
{
    if ($kind === 'date') {
        return 12;
    }

    if ($kind === 'datetime') {
        return 18;
    }

    if (!is_numeric($value) || !is_finite((float) $value)) {
        return 0;
    }

    return strlen(($kind === 'money') ? number_format((float) $value, 2, '.', ',') : (string) $value) + 2;
}

/**
 * The <cols> element for the columns that need more than a sheet gives by
 * itself (8.43 characters); '' when none does. Pure.
 *
 * @param array $widths zero-based column index => pg_xlsx_value_width()
 * @return string
 */
function pg_xlsx_cols_xml($widths)
{
    $xml = '';
    ksort($widths);

    foreach ($widths as $index => $width) {
        if ($width > 8) {
            $xml .= '<col min="' . ($index + 1) . '" max="' . ($index + 1) . '" width="' . min(255, (int) $width) . '" customWidth="1"/>';
        }
    }

    return ($xml === '') ? '' : '<cols>' . $xml . '</cols>';
}

/**
 * The widths the numbers, amounts and dates of a list's rows need
 * (pg_xlsx_sheet_rows()'s values).
 *
 * @param array $rows
 * @return array zero-based column index => characters
 */
function pg_xlsx_rows_widths($rows)
{
    $widths = array();

    foreach ($rows as $row) {
        foreach (array_values($row) as $index => $value) {
            if (is_array($value)) {
                $width = isset($value['money'])
                    ? pg_xlsx_value_width($value['money'], 'money')
                    : pg_xlsx_value_width('', (strlen((string) ($value['date'] ?? '')) > 10) ? 'datetime' : 'date');
            } elseif (is_int($value) || is_float($value)) {
                $width = pg_xlsx_value_width($value, 'number');
            } else {
                continue;
            }

            if ($width > ($widths[$index] ?? 0)) {
                $widths[$index] = $width;
            }
        }
    }

    return $widths;
}

/**
 * A sheet name Excel accepts: none of []*?/\: or a control character, no
 * apostrophe at either end, not History (Excel calls the workbook damaged
 * for these, as pg_office_sheet_name_error() refuses them) and at most 31
 * characters.
 *
 * @param string $title
 * @return string
 */
function pg_xlsx_sheet_title($title)
{
    $title = trim(preg_replace('/[\[\]\*\?\/\\\\:\x00-\x1F\x7F]/', ' ', pg_xlsx_clean_text($title)), " '");
    $title = trim(mb_substr($title, 0, 31), " '");

    if (strtolower($title) === 'history') {
        return $title . ' (1)';
    }

    return ($title === '') ? 'Sheet1' : $title;
}

/**
 * One cell of the sheet reader (pg_sheet_rows(): t s, n, b, d or e, and v)
 * as a <c> element of pg_xlsx_write_book(): text inline, a number as it is
 * written, a boolean, an error, a date (style 1), a date and time (style 2)
 * or a time alone (style 3 with seconds, 4 without). A number or date that is not one stays text;
 * no cell, or empty text, gives ''; t blank gives a cell without a value.
 * An optional f sets the format: 'money' shows a number with two decimals
 * (style 6), 'datetime' a date with its time even at midnight. A day before
 * 1 March 1900 is written as Excel's own number, one less than the reader's.
 *
 * @param string     $reference A1
 * @param array|null $cell
 * @param bool       $bold      text in bold (style 5), a heading row's
 * @return string
 */
function pg_xlsx_typed_cell($reference, $cell, $bold = false)
{
    // A cell that is there but holds nothing: an empty grid's cell the file
    // window can type into (includes/fn/office_new.php).
    if (is_array($cell) && isset($cell['t']) && ($cell['t'] === 'blank')) {
        return '<c r="' . $reference . '"/>';
    }

    if (!is_array($cell) || !isset($cell['t'], $cell['v'])) {
        return '';
    }

    $value = (string) $cell['v'];
    $at = ' r="' . $reference . '"';

    switch ($cell['t']) {
        case 'n':
        case 'd':
            if (!is_numeric($value) || !is_finite((float) $value)) {
                break;
            }

            $format = isset($cell['f']) ? (string) $cell['f'] : '';

            if ($cell['t'] === 'n') {
                return '<c' . $at . (($format === 'money') ? ' s="6"' : '') . '><v>' . $value . '</v></c>';
            }

            $serial = (float) $value;
            $style = ((floor($serial) == $serial) && ($format !== 'datetime')) ? 1 : 2;

            if (abs($serial) < 1) {
                $style = (((int) round(abs($serial) * 86400)) % 60) ? 3 : 4;
            } elseif (($serial >= 2) && ($serial < 61)) {
                $value = pg_xlsx_number_text($serial - 1);
            }

            return '<c' . $at . ' s="' . $style . '"><v>' . $value . '</v></c>';

        case 'b':
            return '<c' . $at . ' t="b"><v>' . (($value === '1') ? '1' : '0') . '</v></c>';

        case 'e':
            if (in_array($value, array('#NULL!', '#DIV/0!', '#VALUE!', '#REF!', '#NAME?', '#NUM!', '#N/A'), true)) {
                return '<c' . $at . ' t="e"><v>' . pg_xlsx_xml($value) . '</v></c>';
            }
            break;
    }

    if ($value === '') {
        return '';
    }

    return '<c' . $at . ($bold ? ' s="5"' : '') . ' t="inlineStr"><is><t xml:space="preserve">' . pg_xlsx_cell_xml($value) . '</t></is></c>';
}

/**
 * A workbook of several sheets of typed cells, as the sheet reader gives
 * them (pg_sheet_rows()), each sheet's rows asked for only when it is
 * written and streamed to a temporary file, so one sheet at a time is held.
 * Sheet names are made ones Excel takes and kept apart; a hidden sheet stays
 * hidden, and the first shown sheet is the one open.
 *
 * $rows_of(int $index) gives a sheet's rows, row number => cells from
 * column A (null for a gap); it may throw to stop the write, which then
 * returns false and leaves nothing at $path.
 *
 * A sheet with heading set has its first row's text in bold and that row
 * frozen above the rest.
 *
 * @param array[]  $sheets  name, hidden, heading
 * @param callable $rows_of see above
 * @param string   $path    where to write the .xlsx
 * @return bool
 */
function pg_xlsx_write_book($sheets, $rows_of, $path)
{
    if (!class_exists('ZipArchive') || empty($sheets)) {
        return false;
    }

    $ns = 'http://schemas.openxmlformats.org/';
    $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
    $types = '';
    $list = '';
    $rels = '';
    $taken = array();
    $active = null;
    $temporary = array();
    $sheets = array_values($sheets);

    foreach ($sheets as $index => $sheet) {
        $number = $index + 1;
        $name = pg_xlsx_sheet_title(isset($sheet['name']) ? $sheet['name'] : '');

        // Excel compares sheet names without case.
        for ($copy = 2; isset($taken[mb_strtolower($name)]); $copy++) {
            $suffix = ' (' . $copy . ')';
            $name = rtrim(mb_substr(pg_xlsx_sheet_title(isset($sheet['name']) ? $sheet['name'] : ''), 0, 31 - strlen($suffix))) . $suffix;
        }

        $taken[mb_strtolower($name)] = true;
        $hidden = !empty($sheet['hidden']);

        if (!$hidden && ($active === null)) {
            $active = $index;
        }

        $types .= '<Override PartName="/xl/worksheets/sheet' . $number . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        $list .= '<sheet name="' . pg_xlsx_xml($name) . '" sheetId="' . $number . '"' . ($hidden ? ' state="hidden"' : '') . ' r:id="rId' . $number . '"/>';
        $rels .= '<Relationship Id="rId' . $number . '" Type="' . $ns . 'officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $number . '.xml"/>';
    }

    // A workbook needs a sheet on show: the first one, when all are hidden.
    if ($active === null) {
        $active = 0;
        $list = preg_replace('/ state="hidden"/', '', $list, 1);
    }

    $count = count($sheets);
    $zip = new ZipArchive();

    if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        return false;
    }

    $written = true;

    try {
        foreach ($sheets as $index => $sheet) {
            $file = tempnam(sys_get_temp_dir(), 'pg_xlsx_');
            $handle = ($file !== false) ? fopen($file, 'wb') : false;

            if ($handle === false) {
                throw new RuntimeException('No temporary file.');
            }

            $temporary[] = $file;
            $heading = !empty($sheet['heading']);
            $pane = $heading ? '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>' : '';
            $view = ($index === $active) ? ' tabSelected="1"' : '';
            fwrite($handle, $head . '<worksheet xmlns="' . $ns . 'spreadsheetml/2006/main">'
                . ((($view !== '') || $heading) ? '<sheetViews><sheetView' . $view . ' workbookViewId="0"' . (($pane !== '') ? '>' . $pane . '</sheetView>' : '/>') . '</sheetViews>' : ''));

            // The widths stand before the rows and are known after them: room
            // is kept for the first hundred columns, and blanks there are
            // nothing to a reader.
            $widths = array();
            $widths_at = ftell($handle);
            $widths_room = 6400;
            fwrite($handle, str_repeat(' ', $widths_room) . '<sheetData>');

            foreach (call_user_func($rows_of, $index) as $number => $cells) {
                $xml = '';

                foreach ((array) $cells as $column => $cell) {
                    $xml .= pg_xlsx_typed_cell(pg_xlsx_column_letter((int) $column) . (int) $number, $cell, $heading && ((int) $number === 1));

                    if (($column < 100) && isset($cell['t'], $cell['v']) && (($cell['t'] === 'n') || ($cell['t'] === 'd'))) {
                        $format = (string) ($cell['f'] ?? '');
                        $kind = ($cell['t'] === 'n')
                            ? (($format === 'money') ? 'money' : 'number')
                            : ((($format === 'datetime') || ((abs((float) $cell['v']) >= 1) && (strpos((string) $cell['v'], '.') !== false))) ? 'datetime' : 'date');
                        $widths[$column] = max($widths[$column] ?? 0, pg_xlsx_value_width($cell['v'], $kind));
                    }
                }

                if ($xml !== '') {
                    fwrite($handle, '<row r="' . (int) $number . '">' . $xml . '</row>');
                }
            }

            fwrite($handle, '</sheetData></worksheet>');
            fseek($handle, $widths_at);
            fwrite($handle, substr(pg_xlsx_cols_xml($widths), 0, $widths_room));
            fclose($handle);
            $zip->addFile($file, 'xl/worksheets/sheet' . ($index + 1) . '.xml');
        }
    } catch (Throwable $exception) {
        $written = false;
    }

    if ($written) {
        $zip->addFromString('[Content_Types].xml', $head
            . '<Types xmlns="' . $ns . 'package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . $types
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>');
        $zip->addFromString('_rels/.rels', $head
            . '<Relationships xmlns="' . $ns . 'package/2006/relationships">'
            . '<Relationship Id="rId1" Type="' . $ns . 'officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>');
        $zip->addFromString('xl/workbook.xml', $head
            . '<workbook xmlns="' . $ns . 'spreadsheetml/2006/main" xmlns:r="' . $ns . 'officeDocument/2006/relationships">'
            . '<bookViews><workbookView activeTab="' . $active . '"/></bookViews>'
            . '<sheets>' . $list . '</sheets>'
            . '</workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', $head
            . '<Relationships xmlns="' . $ns . 'package/2006/relationships">'
            . $rels
            . '<Relationship Id="rId' . ($count + 1) . '" Type="' . $ns . 'officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>');
        // Seven cell formats: 0 plain, 1 a date (built-in format 14), 2 a
        // date and time (22), 3 a time with seconds (21, h:mm:ss), 4 a time
        // (20, h:mm), 5 bold text (a heading row), 6 money (4, #,##0.00).
        $zip->addFromString('xl/styles.xml', $head
            . '<styleSheet xmlns="' . $ns . 'spreadsheetml/2006/main">'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="7"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="14" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="22" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="21" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="20" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>');
        $written = $zip->close();
    } else {
        // Nothing is left at $path: the archive is dropped unwritten.
        $zip->unchangeAll();
        $zip->close();
        @unlink($path);
    }

    foreach ($temporary as $file) {
        @unlink($file);
    }

    return $written;
}

/**
 * A one-sheet workbook from nothing: heading row in bold and frozen, data
 * underneath.
 *
 * @param array  $columns     The heading texts
 * @param array  $rows        Lists of values (pg_xlsx_sheet_rows())
 * @param string $path        Where to write the .xlsx
 * @param string $sheet_title
 * @return bool
 */
function pg_xlsx_write_plain($columns, $rows, $path, $sheet_title)
{
    if (!class_exists('ZipArchive')) {
        return false;
    }

    $ns = 'http://schemas.openxmlformats.org/';
    $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";

    $last_cell = pg_xlsx_column_letter(max(0, count($columns) - 1)) . (count($rows) + 1);

    $sheet = $head .
        '<worksheet xmlns="' . $ns . 'spreadsheetml/2006/main">' .
        '<dimension ref="A1:' . $last_cell . '"/>' .
        '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>' .
        pg_xlsx_cols_xml(pg_xlsx_rows_widths($rows)) .
        '<sheetData>' .
        pg_xlsx_sheet_rows(array($columns), 1, 1) .
        pg_xlsx_sheet_rows($rows, 2) .
        '</sheetData></worksheet>';

    $parts = array(
        '[Content_Types].xml' => $head .
            '<Types xmlns="' . $ns . 'package/2006/content-types">' .
            '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>' .
            '<Default Extension="xml" ContentType="application/xml"/>' .
            '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>' .
            '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>' .
            '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' .
            '<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>' .
            '</Types>',
        '_rels/.rels' => $head .
            '<Relationships xmlns="' . $ns . 'package/2006/relationships">' .
            '<Relationship Id="rId1" Type="' . $ns . 'officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>' .
            '</Relationships>',
        'xl/workbook.xml' => $head .
            '<workbook xmlns="' . $ns . 'spreadsheetml/2006/main" xmlns:r="' . $ns . 'officeDocument/2006/relationships">' .
            '<bookViews><workbookView activeTab="0"/></bookViews>' .
            '<sheets><sheet name="' . pg_xlsx_xml(pg_xlsx_sheet_title($sheet_title)) . '" sheetId="1" r:id="rId1"/></sheets>' .
            '</workbook>',
        'xl/_rels/workbook.xml.rels' => $head .
            '<Relationships xmlns="' . $ns . 'package/2006/relationships">' .
            '<Relationship Id="rId1" Type="' . $ns . 'officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>' .
            '<Relationship Id="rId2" Type="' . $ns . 'officeDocument/2006/relationships/styles" Target="styles.xml"/>' .
            '<Relationship Id="rId3" Type="' . $ns . 'officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>' .
            '</Relationships>',
        // Text is carried inline, so the shared strings table is empty; it is
        // present because some readers look for it before the sheet.
        'xl/sharedStrings.xml' => $head .
            '<sst xmlns="' . $ns . 'spreadsheetml/2006/main" count="0" uniqueCount="0"/>',
        // Five cell formats: 0 plain, 1 the bold heading, 2 a date (built-in
        // format 14), 3 a date and time (built-in 22), 4 money (built-in 4,
        // #,##0.00). Fills and borders are
        // required by Excel even when nothing uses them.
        'xl/styles.xml' => $head .
            '<styleSheet xmlns="' . $ns . 'spreadsheetml/2006/main">' .
            '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>' .
            '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>' .
            '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>' .
            '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>' .
            '<cellXfs count="5"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>' .
            '<xf numFmtId="14" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="22" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>' .
            '<xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs>' .
            '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>' .
            '</styleSheet>',
        'xl/worksheets/sheet1.xml' => $sheet,
    );

    $zip = new ZipArchive();

    if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        return false;
    }

    foreach ($parts as $name => $part) {
        $zip->addFromString($name, $part);
    }

    return $zip->close();
}

/**
 * A number as the text of a <v> element: up to ten decimals, no trailing
 * zeros, never the exponent form.
 *
 * @param int|float $value
 * @return string
 */
function pg_xlsx_number_text($value)
{
    if (is_int($value)) {
        return (string) $value;
    }

    $text = rtrim(rtrim(number_format((float) $value, 10, '.', ''), '0'), '.');

    return (($text === '') || ($text === '-0')) ? '0' : $text;
}

/**
 * A one-sheet workbook with fixed rows above the data: a help note, a
 * heading row, column widths and merged cells, the way an import sheet of
 * another program is laid out. The rows are data in code, so no template
 * file is needed.
 *
 * $layout:
 *   title      the sheet name
 *   first_row  the row number of the first data row
 *   columns    how many data columns: every one gets a bordered cell
 *   widths     column index => width
 *   head       row number => array('cells' => column index => text,
 *              'style' => 'note' | 'heading', 'height' => points or 0,
 *              'size' => font size of a note)
 *   merge      cell ranges merged in the head, e.g. 'A1:F1'
 *   formats    column index => number format code of the data cells
 *
 * A data row is an array keyed by column index. An int or a float is a
 * number, array('date' => 'Y-m-d' or 'Y-m-d H:i') a date (pg_xlsx_date_serial())
 * in its column's format, anything else inline text, never a formula. An
 * empty value leaves the bordered cell empty.
 *
 * @param array  $layout
 * @param iterable $rows  An array, or rows read one at a time
 * @param string $path  Where to write the .xlsx
 * @return bool
 */
function pg_xlsx_write_layout($layout, $rows, $path)
{
    if (!class_exists('ZipArchive')) {
        return false;
    }

    $first_row = max(1, (int) ($layout['first_row'] ?? 2));
    $columns = max(1, (int) ($layout['columns'] ?? 1));
    $formats = isset($layout['formats']) ? (array) $layout['formats'] : array();

    // Fonts, number formats and cell formats are collected as the cells ask
    // for them; a cell names its format by index.
    $fonts = array('<font><sz val="11"/><name val="Arial"/><family val="2"/></font>');
    $num_fmts = array();
    $xfs = array('<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>');
    $xf_index = array();

    $style = function ($bold, $size, $border, $wrap, $format) use (&$fonts, &$num_fmts, &$xfs, &$xf_index) {
        $key = serialize(array($bold, $size, $border, $wrap, $format));

        if (isset($xf_index[$key])) {
            return $xf_index[$key];
        }

        $font = '<font>' . ($bold ? '<b/>' : '') . '<sz val="' . (float) $size . '"/><name val="Arial"/><family val="2"/></font>';
        $font_id = array_search($font, $fonts, true);
        if ($font_id === false) {
            $fonts[] = $font;
            $font_id = count($fonts) - 1;
        }

        // 0 General, 4 #,##0.00, 14 a short date; anything else is the
        // workbook's own from 164 up.
        $builtin = array('' => 0, '#,##0.00' => 4, 'mm-dd-yy' => 14);
        if (isset($builtin[$format])) {
            $fmt_id = $builtin[$format];
        } else {
            if (!isset($num_fmts[$format])) {
                $num_fmts[$format] = 164 + count($num_fmts);
            }
            $fmt_id = $num_fmts[$format];
        }

        $alignment = $wrap ? '<alignment vertical="top" wrapText="1"/>' : '<alignment horizontal="left" vertical="center"/>';

        $xfs[] = '<xf numFmtId="' . $fmt_id . '" fontId="' . $font_id . '" fillId="0" borderId="' . ($border ? 1 : 0) . '" xfId="0"' .
            (($fmt_id > 0) ? ' applyNumberFormat="1"' : '') . ' applyFont="1"' . ($border ? ' applyBorder="1"' : '') . ' applyAlignment="1">' . $alignment . '</xf>';
        $xf_index[$key] = count($xfs) - 1;

        return $xf_index[$key];
    };

    // The sheet's rows go to a temporary file a part at a time: the sheet of
    // twenty thousand rows is larger than many hosts let one request hold.
    $rows_file = tempnam(sys_get_temp_dir(), 'pg_xlsx_');
    $handle = ($rows_file !== false) ? fopen($rows_file, 'w+b') : false;

    if ($handle === false) {
        return false;
    }

    $written = true;
    $data = '';
    $last_row = $first_row - 1;
    $head = isset($layout['head']) ? (array) $layout['head'] : array();
    ksort($head);

    foreach ($head as $number => $row) {
        $number = (int) $number;
        if (($number < 1) || ($number >= $first_row)) {
            continue;
        }

        $note = (($row['style'] ?? '') === 'note');
        $s = $note ? $style(true, $row['size'] ?? 11, false, true, '') : $style(true, 11, true, false, '');
        $height = (float) ($row['height'] ?? 0);

        $data .= '<row r="' . $number . '"' . (($height > 0) ? ' ht="' . $height . '" customHeight="1"' : '') . '>';
        $cells = isset($row['cells']) ? (array) $row['cells'] : array();
        ksort($cells);
        foreach ($cells as $index => $text) {
            $data .= '<c r="' . pg_xlsx_column_letter((int) $index) . $number . '" s="' . $s . '" t="inlineStr"><is><t xml:space="preserve">' . pg_xlsx_cell_xml($text) . '</t></is></c>';
        }
        $data .= '</row>';
    }

    $number = $first_row - 1;

    foreach ($rows as $row) {
        $number++;
        $row = (array) $row;
        $width = max($columns, empty($row) ? 0 : max(array_keys($row)) + 1);
        $data .= '<row r="' . $number . '">';

        for ($index = 0; $index < $width; $index++) {
            $value = $row[$index] ?? null;
            $format = (string) ($formats[$index] ?? '');
            $reference = pg_xlsx_column_letter($index) . $number;

            if (is_array($value)) {
                $serial = isset($value['date']) ? pg_xlsx_date_serial($value['date']) : null;
                $value = ($serial === null) ? (string) ($value['date'] ?? '') : $serial;
                if ($serial !== null) {
                    $data .= '<c r="' . $reference . '" s="' . $style(false, 11, true, false, ($format === '') ? 'mm-dd-yy' : $format) . '"><v>' . pg_xlsx_number_text($serial) . '</v></c>';
                    continue;
                }
            }

            $s = $style(false, 11, true, false, $format);

            if (($value === null) || ($value === '') || is_bool($value)) {
                $data .= '<c r="' . $reference . '" s="' . $s . '"/>';
            } elseif (is_int($value) || (is_float($value) && is_finite($value))) {
                $data .= '<c r="' . $reference . '" s="' . $s . '"><v>' . pg_xlsx_number_text($value) . '</v></c>';
            } else {
                $value = is_float($value) ? pg_xlsx_not_finite_text($value) : $value;
                $data .= '<c r="' . $reference . '" s="' . $s . '" t="inlineStr"><is><t xml:space="preserve">' . pg_xlsx_cell_xml($value) . '</t></is></c>';
            }
        }

        $data .= '</row>';
        $last_row = $number;

        if (strlen($data) > 262144) {
            $written = $written && (fwrite($handle, $data) === strlen($data));
            $data = '';
        }
    }

    $written = $written && (fwrite($handle, $data) === strlen($data));

    $cols = '';
    $widths = isset($layout['widths']) ? (array) $layout['widths'] : array();
    ksort($widths);
    foreach ($widths as $index => $width) {
        $cols .= '<col min="' . ((int) $index + 1) . '" max="' . ((int) $index + 1) . '" width="' . (float) $width . '" customWidth="1"/>';
    }

    $merges = '';
    foreach ((array) ($layout['merge'] ?? array()) as $range) {
        if (preg_match('/^[A-Z]{1,3}[0-9]+:[A-Z]{1,3}[0-9]+$/', (string) $range)) {
            $merges .= '<mergeCell ref="' . $range . '"/>';
        }
    }

    $ns = 'http://schemas.openxmlformats.org/';
    $head_xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";

    $sheet_head = $head_xml .
        '<worksheet xmlns="' . $ns . 'spreadsheetml/2006/main">' .
        '<dimension ref="A1:' . pg_xlsx_column_letter($columns - 1) . max(1, $last_row) . '"/>' .
        '<sheetViews><sheetView showGridLines="0" workbookViewId="0"/></sheetViews>' .
        '<sheetFormatPr defaultRowHeight="15"/>' .
        (($cols !== '') ? '<cols>' . $cols . '</cols>' : '') .
        '<sheetData>';
    $sheet_tail = '</sheetData>' .
        (($merges !== '') ? '<mergeCells count="' . substr_count($merges, '<mergeCell ') . '">' . $merges . '</mergeCells>' : '') .
        '</worksheet>';

    $fmt_xml = '';
    foreach ($num_fmts as $code => $id) {
        $fmt_xml .= '<numFmt numFmtId="' . $id . '" formatCode="' . pg_xlsx_xml($code) . '"/>';
    }

    $styles = $head_xml .
        '<styleSheet xmlns="' . $ns . 'spreadsheetml/2006/main">' .
        (($fmt_xml !== '') ? '<numFmts count="' . count($num_fmts) . '">' . $fmt_xml . '</numFmts>' : '') .
        '<fonts count="' . count($fonts) . '">' . implode('', $fonts) . '</fonts>' .
        '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>' .
        '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>' .
        '<border><left style="thin"><color rgb="FFB8B8B8"/></left><right style="thin"><color rgb="FFB8B8B8"/></right><top style="thin"><color rgb="FFB8B8B8"/></top><bottom style="thin"><color rgb="FFB8B8B8"/></bottom><diagonal/></border></borders>' .
        '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>' .
        '<cellXfs count="' . count($xfs) . '">' . implode('', $xfs) . '</cellXfs>' .
        '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>' .
        '</styleSheet>';

    $parts = array(
        '[Content_Types].xml' => $head_xml .
            '<Types xmlns="' . $ns . 'package/2006/content-types">' .
            '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>' .
            '<Default Extension="xml" ContentType="application/xml"/>' .
            '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>' .
            '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>' .
            '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' .
            '<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>' .
            '</Types>',
        '_rels/.rels' => $head_xml .
            '<Relationships xmlns="' . $ns . 'package/2006/relationships">' .
            '<Relationship Id="rId1" Type="' . $ns . 'officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>' .
            '</Relationships>',
        'xl/workbook.xml' => $head_xml .
            '<workbook xmlns="' . $ns . 'spreadsheetml/2006/main" xmlns:r="' . $ns . 'officeDocument/2006/relationships">' .
            '<bookViews><workbookView activeTab="0"/></bookViews>' .
            '<sheets><sheet name="' . pg_xlsx_xml(pg_xlsx_sheet_title($layout['title'] ?? '')) . '" sheetId="1" r:id="rId1"/></sheets>' .
            '</workbook>',
        'xl/_rels/workbook.xml.rels' => $head_xml .
            '<Relationships xmlns="' . $ns . 'package/2006/relationships">' .
            '<Relationship Id="rId1" Type="' . $ns . 'officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>' .
            '<Relationship Id="rId2" Type="' . $ns . 'officeDocument/2006/relationships/styles" Target="styles.xml"/>' .
            '<Relationship Id="rId3" Type="' . $ns . 'officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>' .
            '</Relationships>',
        'xl/sharedStrings.xml' => $head_xml .
            '<sst xmlns="' . $ns . 'spreadsheetml/2006/main" count="0" uniqueCount="0"/>',
        'xl/styles.xml' => $styles,
    );

    // The head names the last row, known only now, so the rows are copied
    // behind it into the sheet's own file.
    $sheet_file = tempnam(sys_get_temp_dir(), 'pg_xlsx_');
    $sheet = ($sheet_file !== false) ? fopen($sheet_file, 'wb') : false;

    if ($sheet !== false) {
        $length = ftell($handle);
        rewind($handle);
        $written = $written && (fwrite($sheet, $sheet_head) === strlen($sheet_head))
            && (stream_copy_to_stream($handle, $sheet) === $length)
            && (fwrite($sheet, $sheet_tail) === strlen($sheet_tail));
        $written = fclose($sheet) && $written;
    } else {
        $written = false;
    }

    fclose($handle);
    @unlink($rows_file);

    $zip = new ZipArchive();

    if ($written && ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true)) {
        foreach ($parts as $name => $part) {
            $zip->addFromString($name, $part);
        }

        $written = $zip->addFile($sheet_file, 'xl/worksheets/sheet1.xml');
        $written = $zip->close() && $written;
    } else {
        $written = false;
    }

    if ($sheet_file !== false) {
        @unlink($sheet_file);
    }

    return $written;
}
