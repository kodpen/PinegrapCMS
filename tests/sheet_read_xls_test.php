<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the .xls side of the importers' sheet reader (includes/fn/sheet_read.php,
 * includes/sheet_read_xls.php) on workbooks built here byte by byte: the
 * shapes Excel and other writers give that LibreOffice's own .xls files do
 * not, each read as PHPExcel read the same file.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// -- building an .xls ------------------------------------------------------

/**
 * One BIFF record.
 */
function sheet_read_xls_test_record($code, $body)
{
	return pack('vv', $code, strlen($body)) . $body;
}

/**
 * A stream in a compound file (OLE2): its FAT sectors, a directory sector
 * and the stream's own sectors, as the reader and PHPExcel read it (up to
 * 109 FAT sectors, about 7 MB). The stream is padded to 4,096 bytes so it
 * lies in big blocks.
 */
function sheet_read_xls_test_ole($stream, $name = 'Workbook')
{
	$stream = str_pad($stream, max(4096, (int) ceil(strlen($stream) / 512) * 512), "\0");
	$sectors = (int) (strlen($stream) / 512);
	$end = 0xFFFFFFFE;
	$free = 0xFFFFFFFF;
	$fats = (int) ceil(($sectors + 2) / 127);
	$difat = '';

	for ($index = 0; $index < 109; $index++) {
		$difat .= pack('V', ($index < $fats) ? $index : $free);
	}

	$header = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1" . str_repeat("\0", 16)
		. pack('vvvvv', 0x3E, 3, 0xFFFE, 9, 6) . str_repeat("\0", 6)
		. pack('VVVVVVVVV', 0, $fats, $fats, 0, 4096, $end, 0, $end, 0) . $difat;

	$fat = array_merge(array_fill(0, $fats, 0xFFFFFFFD), array($end));

	for ($index = 0; $index < $sectors; $index++) {
		$fat[] = ($index === $sectors - 1) ? $end : ($fats + 2 + $index);
	}

	$fat = array_pad($fat, $fats * 128, $free);
	$fat_sector = '';

	foreach ($fat as $entry) {
		$fat_sector .= pack('V', $entry);
	}

	$entry = function ($name, $type, $child, $start, $size) {
		$utf16 = ($name === '') ? '' : iconv('UTF-8', 'UTF-16LE', $name) . "\0\0";

		return str_pad($utf16, 64, "\0") . pack('vCC', strlen($utf16), $type, 1)
			. pack('VVV', 0xFFFFFFFF, 0xFFFFFFFF, $child) . str_repeat("\0", 36)
			. pack('VVV', $start, $size, 0);
	};

	$directory = $entry('Root Entry', 5, 1, $end, 0) . $entry($name, 2, 0xFFFFFFFF, $fats + 1, strlen($stream))
		. $entry('', 0, 0xFFFFFFFF, 0, 0) . $entry('', 0, 0xFFFFFFFF, 0, 0);

	return $header . $fat_sector . $directory . $stream;
}

/**
 * The SST and its CONTINUE records for a list of strings, each record's
 * body at most $cap bytes. A string is array(text, formatting runs, phonetic
 * bytes, the characters after a split written as UTF-16). A split inside a
 * string's characters starts the next record with the option byte, as Excel
 * writes it; a split inside its runs or phonetic bytes does not.
 *
 * @return string[] the record bodies, the SST first
 */
function sheet_read_xls_test_sst($strings, $cap)
{
	$records = array(pack('VV', count($strings), count($strings)));
	$last = 0;

	foreach ($strings as $string) {
		list($text, $runs, $ext, $switch) = array_pad($string, 4, false);
		$chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
		$latin = @iconv('UTF-8', 'ISO-8859-1', $text);
		$compressed = ($latin !== false) && (iconv('ISO-8859-1', 'UTF-8', $latin) === $text);
		$flags = ($compressed ? 0 : 1) | ($runs ? 8 : 0) | (($ext !== '') && ($ext !== false) ? 4 : 0);
		$head = pack('vC', count($chars), $flags) . ($runs ? pack('v', $runs) : '') . (($flags & 4) ? pack('V', strlen($ext)) : '');

		if ($cap - strlen($records[$last]) < strlen($head) + 1) {
			$records[++$last] = '';
		}

		$records[$last] .= $head;

		while (!empty($chars)) {
			if ($cap - strlen($records[$last]) <= ($compressed ? 0 : 1)) {
				if ($switch) {
					$compressed = false;
				}

				$records[++$last] = chr($compressed ? 0 : 1);
			}

			$width = $compressed ? 1 : 2;
			$take = array_splice($chars, 0, min(count($chars), (int) floor(($cap - strlen($records[$last])) / $width)));
			$records[$last] .= iconv('UTF-8', $compressed ? 'ISO-8859-1' : 'UTF-16LE', implode('', $take));
		}

		$tail = '';

		for ($run = 0; $run < (int) $runs; $run++) {
			$tail .= pack('vv', $run * 2, 0);
		}

		foreach (str_split($tail . (string) $ext) as $byte) {
			if (($byte === '') || (strlen($records[$last]) >= $cap)) {
				if ($byte === '') {
					break;
				}

				$records[++$last] = '';
			}

			$records[$last] .= $byte;
		}
	}

	return $records;
}

/**
 * A BIFF8 workbook with one sheet; $globals are extra workbook records
 * (an SST and its CONTINUE records), $cells the sheet's cell records.
 */
function sheet_read_xls_test_book($globals, $cells)
{
	$xf = function ($format, $style) {
		return sheet_read_xls_test_record(0xE0, pack('vvvCCCCVVv', 0, $format, $style ? 0xFFF5 : 0x0001, 0x20, 0, 0, 0, 0, 0, 0x20C0));
	};

	$book = sheet_read_xls_test_record(0x809, pack('vvvvVV', 0x600, 0x5, 0x0DBB, 0x7CC, 0, 6))
		. sheet_read_xls_test_record(0x42, pack('v', 1200))
		. sheet_read_xls_test_record(0x31, pack('vvvvvCCCCCC', 200, 0, 0x7FFF, 400, 0, 0, 0, 0, 0, 5, 0) . 'Arial');

	for ($index = 0; $index < 16; $index++) {
		$book .= $xf(0, true);
	}

	$book .= $xf(0, false) . $xf(14, false);
	$sheet_record = strlen($book);
	$book .= sheet_read_xls_test_record(0x85, pack('VvCC', 0, 0, 6, 0) . 'Sayfa1') . $globals . sheet_read_xls_test_record(0x0A, '');
	$book = substr_replace($book, pack('V', strlen($book)), $sheet_record + 4, 4);

	return $book . sheet_read_xls_test_record(0x809, pack('vvvvVV', 0x600, 0x10, 0x0DBB, 0x7CC, 0, 6))
		. implode('', $cells) . sheet_read_xls_test_record(0x0A, '');
}

/**
 * A workbook whose column A holds the given shared strings, one a row,
 * written to a temporary file; its path.
 */
function sheet_read_xls_test_strings_file($strings, $cap)
{
	$globals = '';

	foreach (sheet_read_xls_test_sst($strings, $cap) as $index => $body) {
		$globals .= sheet_read_xls_test_record(($index === 0) ? 0xFC : 0x3C, $body);
	}

	$cells = array();

	foreach (array_keys($strings) as $index) {
		$cells[] = sheet_read_xls_test_record(0xFD, pack('vvvV', $index, 0, 16, $index));
	}

	$path = tempnam(sys_get_temp_dir(), 'pg_sheet_xls') . '.xls';
	file_put_contents($path, sheet_read_xls_test_ole(sheet_read_xls_test_book($globals, $cells)));

	return $path;
}

/**
 * Column A of the first sheet as the reader gives it, and its error.
 */
function sheet_read_xls_test_column($path)
{
	$error = 'not run';
	$out = array();

	foreach (pg_sheet_rows($path, 'xls', $error) as $number => $row) {
		$out[$number] = isset($row[0]['v']) ? $row[0]['v'] : null;
	}

	return array($out, $error);
}

// -- shared strings across CONTINUE records ---------------------------------

// Excel and LibreOffice split the shared string table into CONTINUE records
// every 8,224 bytes; a workbook of a few thousand styled descriptions has a
// string's formatting runs cut by such a split. The library walked past the
// CONTINUE header there and refused the whole file; PHPExcel read every
// string (checked on this file before PHPExcel was removed).
function test_sheet_read_xls_shared_strings_with_runs_across_records()
{
	$strings = array();
	$want = array();

	for ($index = 0; $index < 12; $index++) {
		$text = ($index % 3) ? 'Satır ' . $index . ' açıklama Ödeme' : 'Row ' . $index . ' plain text';
		$strings[] = array($text, ($index % 4 === 1) ? 2 : 0, ($index === 5) ? "\1\2\3\4\5\6" : '');
		$want[$index + 1] = $text;
	}

	$path = sheet_read_xls_test_strings_file($strings, 40);
	list($read, $error) = sheet_read_xls_test_column($path);
	unlink($path);

	pg_assert_same('', $error, 'the file is read');
	pg_assert_same($want, $read, 'every string, its runs and phonetic bytes skipped across records');
}

// A string written one byte a character can go on two bytes a character in
// the next CONTINUE record (its option byte says so). The library kept only
// the last character of the part before the split.
function test_sheet_read_xls_shared_string_changing_width_across_records()
{
	$strings = array();
	$want = array();

	for ($index = 0; $index < 10; $index++) {
		$text = ($index % 2) ? 'Havale gönderen şirket ' . $index : 'Plain Latin text number ' . $index . ' continues';
		$strings[] = array($text, 0, '', ($index % 2) === 0);
		$want[$index + 1] = $text;
	}

	$path = sheet_read_xls_test_strings_file($strings, 30);
	list($read, $error) = sheet_read_xls_test_column($path);
	unlink($path);

	pg_assert_same('', $error, 'the file is read');
	pg_assert_same($want, $read, 'each string whole');
}

// A string longer than a record, over several CONTINUE records, and one
// whose head starts a record.
function test_sheet_read_xls_long_shared_string()
{
	$long = str_repeat('Uzun açıklama ğüşiöç ', 40);
	$path = sheet_read_xls_test_strings_file(array(array($long), array('İkinci'), array(str_repeat('x', 29)), array('Son')), 30);
	list($read, $error) = sheet_read_xls_test_column($path);
	unlink($path);

	pg_assert_same('', $error, 'the file is read');
	pg_assert_same(array(1 => $long, 2 => 'İkinci', 3 => str_repeat('x', 29), 4 => 'Son'), $read, 'every string');
}

// -- memory -----------------------------------------------------------------

// A product list of 6,000 rows and ten columns (60,000 cells, a 1.3 MB
// workbook stream). PHPExcel read it at a 24.5 MB peak; the reader kept the
// library's cell, its formatted text and eight details for every cell, over
// 100 MB, so a list PHPExcel read under a 128 MB limit stopped the import
// with a fatal error.
function test_sheet_read_xls_memory_stays_near_the_cells()
{
	// The peak is measured from here, which needs PHP 8.2.
	if (!function_exists('memory_reset_peak_usage')) {
		return;
	}

	$strings = array();
	$cells = array();

	for ($row = 0; $row < 6000; $row++) {
		$strings[] = array('Açıklama satırı ' . $row);
		$cells[] = sheet_read_xls_test_record(0x0203, pack('vvv', $row, 0, 17) . pack('d', 46000 + $row));
		$cells[] = sheet_read_xls_test_record(0xFD, pack('vvvV', $row, 1, 16, $row));

		for ($column = 2; $column < 10; $column++) {
			$cells[] = sheet_read_xls_test_record(0x0203, pack('vvv', $row, $column, 16) . pack('d', $row * 1.25 + $column));
		}
	}

	$globals = '';

	foreach (sheet_read_xls_test_sst($strings, 8224) as $index => $body) {
		$globals .= sheet_read_xls_test_record(($index === 0) ? 0xFC : 0x3C, $body);
	}

	$path = tempnam(sys_get_temp_dir(), 'pg_sheet_xls') . '.xls';
	file_put_contents($path, sheet_read_xls_test_ole(sheet_read_xls_test_book($globals, $cells)));
	unset($strings, $cells, $globals);

	$error = 'not run';
	$rows = 0;
	$last = null;
	$before = memory_get_usage();
	memory_reset_peak_usage();

	foreach (pg_sheet_rows($path, 'xls', $error) as $number => $row) {
		$rows++;
		$last = $row;
	}

	$used = memory_get_peak_usage() - $before;
	unlink($path);

	pg_assert_same('', $error, 'the file is read');
	pg_assert_same(6000, $rows, 'every row');
	pg_assert_same(array('t' => 'd', 'v' => '51999'), $last[0], 'a date cell');
	pg_assert_same(array('t' => 's', 'v' => 'Açıklama satırı 5999'), $last[1], 'a shared string');
	pg_assert_same(array('t' => 'n', 'v' => '7500.75'), $last[2], 'a number');
	pg_assert_true($used < 40 * 1024 * 1024, 'read within 40 MB (used ' . round($used / 1048576, 1) . ' MB)');
}

// -- number formats that show leading zeros ----------------------------------

// A whole number under a custom format of zeros (FORMAT 164, its cell style
// the 19th XF) reads as the sheet shows it; general, date and decimal
// values as before.
function test_sheet_read_xls_keeps_a_formats_leading_zeros()
{
	$code = '00000000000';
	$globals = sheet_read_xls_test_record(0x41E, pack('vvC', 164, strlen($code), 0) . $code)
		. sheet_read_xls_test_record(0xE0, pack('vvvCCCCVVv', 0, 164, 0x0001, 0x20, 0, 0, 0, 0, 0, 0x20C0));
	$number = function ($row, $xf, $value) {
		return sheet_read_xls_test_record(0x203, pack('vvv', $row, 0, $xf) . pack('d', $value));
	};
	$cells = array($number(0, 18, 5321234567), $number(1, 16, 6100), $number(2, 17, 46343), $number(3, 18, 12.5), $number(4, 18, 12345678901));
	$path = tempnam(sys_get_temp_dir(), 'pg_sheet_xls') . '.xls';
	file_put_contents($path, sheet_read_xls_test_ole(sheet_read_xls_test_book($globals, $cells)));

	$error = 'not run';
	$read = array();

	foreach (pg_sheet_rows($path, 'xls', $error) as $row_number => $row) {
		$read[$row_number] = array($row[0]['t'], $row[0]['v']);
	}

	unlink($path);

	pg_assert_same('', $error, 'the file is read');
	pg_assert_same(array(
		1 => array('s', '05321234567'),
		2 => array('n', '6100'),
		3 => array('d', '46343'),
		4 => array('n', '12.5'),
		5 => array('n', '12345678901'),
	), $read);
}

// Excel keeps 15 significant digits, and shows a 15-digit whole number (a
// tracking or reference number typed as a number) in full; the reader wrote
// the float with PHP's 14-digit precision, so 123456789012345 came out as
// 1.2345678901234E+14, its last digit lost. A .xlsx of the same cells read
// every digit.
function test_sheet_read_xls_keeps_fifteen_significant_digits()
{
	$number = function ($row, $value) {
		return sheet_read_xls_test_record(0x203, pack('vvv', $row, 0, 16) . pack('d', $value));
	};
	$values = array(123456789012345, 987654321098765, 1234567.12345678, 0.1 + 0.2, 12.5, -0.01, 3, 1e20, 0.00001);
	$cells = array();

	foreach ($values as $row => $value) {
		$cells[] = $number($row, $value);
	}

	$path = tempnam(sys_get_temp_dir(), 'pg_sheet_xls') . '.xls';
	file_put_contents($path, sheet_read_xls_test_ole(sheet_read_xls_test_book('', $cells)));
	list($read, $error) = sheet_read_xls_test_column($path);
	unlink($path);

	pg_assert_same('', $error, 'the file is read');
	pg_assert_same(array(
		1 => '123456789012345',
		2 => '987654321098765',
		3 => '1234567.12345678',
		4 => '0.3',
		5 => '12.5',
		6 => '-0.01',
		7 => '3',
		8 => '1.0E+20',
		9 => '0.00001',
	), $read);
}

// The same in an .xls counting from 1904 (its DATEMODE record): a time alone
// stays a fraction of a day, a date moves to the 1900 count.
function test_sheet_read_xls_a_time_alone_in_a_1904_workbook()
{
	$cells = array(
		sheet_read_xls_test_record(0x203, pack('vvv', 0, 0, 17) . pack('d', 0.4375)),
		sheet_read_xls_test_record(0x203, pack('vvv', 1, 0, 17) . pack('d', 45000)),
	);
	$path = tempnam(sys_get_temp_dir(), 'pg_sheet_xls') . '.xls';
	file_put_contents($path, sheet_read_xls_test_ole(sheet_read_xls_test_book(sheet_read_xls_test_record(0x22, pack('v', 1)), $cells)));
	list($read, $error) = sheet_read_xls_test_column($path);
	unlink($path);

	pg_assert_same('', $error, 'the file is read');
	pg_assert_same(array(1 => '0.4375', 2 => '46462'), $read);
}

// The same in an .xls: Excel's day 1 is 1900-01-01 and its day 59
// 1900-02-28, a day after the count from 30 December 1899.
function test_sheet_read_xls_dates_before_march_1900()
{
	$cells = array();

	foreach (array(1, 59, 61) as $row => $value) {
		$cells[] = sheet_read_xls_test_record(0x203, pack('vvv', $row, 0, 17) . pack('d', $value));
	}

	$path = tempnam(sys_get_temp_dir(), 'pg_sheet_xls') . '.xls';
	file_put_contents($path, sheet_read_xls_test_ole(sheet_read_xls_test_book('', $cells)));
	list($read, $error) = sheet_read_xls_test_column($path);
	unlink($path);

	pg_assert_same('', $error, 'the file is read');
	pg_assert_same(array(1 => '1900-01-01', 2 => '1900-02-28', 3 => '1900-03-01'), array_map('pg_sheet_date_text', $read));
}

// -- records the reader does not use -----------------------------------------

// The library walks every column of a COLINFO record, every cell of a
// HYPER record's range and every range a MERGEDCELLS record counts, though
// the reader keeps none of it: 2,000 COLINFO records over 65,536 columns (a
// 34 KB file) held the import for eight seconds, and one link over a
// 65,536 x 256 range filled the memory.
function test_sheet_read_xls_unused_records_cost_nothing()
{
	$cells = array();

	for ($index = 0; $index < 2000; $index++) {
		$cells[] = sheet_read_xls_test_record(0x7D, pack('vvvvvv', 0, 65535, 2000, 15, 0, 0));
	}

	$cells[] = sheet_read_xls_test_record(0x1B8, pack('vvvv', 0, 65535, 0, 255) . str_repeat("\0", 24));
	$cells[] = sheet_read_xls_test_record(0xE5, pack('v', 65535) . str_repeat("\0", 8));
	$cells[] = sheet_read_xls_test_record(0x203, pack('vvv', 0, 0, 16) . pack('d', 7));
	$path = tempnam(sys_get_temp_dir(), 'pg_sheet_xls') . '.xls';
	file_put_contents($path, sheet_read_xls_test_ole(sheet_read_xls_test_book('', $cells)));
	$started = microtime(true);
	list($read, $error) = sheet_read_xls_test_column($path);
	$seconds = microtime(true) - $started;
	unlink($path);

	pg_assert_same('', $error, 'the file is read');
	pg_assert_same(array(1 => '7'), $read, 'its one cell');
	pg_assert_true($seconds < 1, 'read within a second (took ' . round($seconds, 2) . ' s)');
}

// -- columns past IV -----------------------------------------------------------

// A BIFF5 or BIFF8 sheet has 256 columns (A to IV), as Excel and LibreOffice
// write them. A cell record naming column 60,000 had every row padded to
// 60,000 cells (2,000 rows in a 6 KB file: a second), and a MULRK record
// whose last column disagrees with its length made the library read 65,000
// cells out of the bytes after it: 2,000 of them (23 KB) filled 1 GB.
function test_sheet_read_xls_refuses_a_column_past_iv()
{
	$files = array(
		'a number in column 60,000' => array(sheet_read_xls_test_record(0x203, pack('vvv', 0, 60000, 16) . pack('d', 1))),
		'a text cell in column 256' => array(sheet_read_xls_test_record(0x204, pack('vvvvC', 0, 256, 16, 1, 0) . 'x')),
		'a MULRK past its length' => array(sheet_read_xls_test_record(0xBD, pack('vvvVv', 0, 0, 16, 2, 65000))),
		'a MULRK ending past IV' => array(sheet_read_xls_test_record(0xBD, pack('vvvVvVv', 0, 255, 16, 2, 16, 6, 256))),
	);

	foreach ($files as $label => $cells) {
		$path = tempnam(sys_get_temp_dir(), 'pg_sheet_xls') . '.xls';
		file_put_contents($path, sheet_read_xls_test_ole(sheet_read_xls_test_book('', $cells)));
		list($read, $error) = sheet_read_xls_test_column($path);
		unlink($path);

		pg_assert_same('read', $error, $label . ': refused');
	}

	// Column IV itself, and a MULRK that ends there, are read.
	$cells = array(
		sheet_read_xls_test_record(0x203, pack('vvv', 0, 255, 16) . pack('d', 5)),
		sheet_read_xls_test_record(0xBD, pack('vvvVvVv', 1, 254, 16, 2, 16, 26, 255)),
	);
	$path = tempnam(sys_get_temp_dir(), 'pg_sheet_xls') . '.xls';
	file_put_contents($path, sheet_read_xls_test_ole(sheet_read_xls_test_book('', $cells)));
	$error = 'not run';
	$read = array();

	foreach (pg_sheet_rows($path, 'xls', $error) as $number => $row) {
		$read[$number] = array(count($row), $row[count($row) - 1]['v']);
	}

	unlink($path);

	pg_assert_same('', $error, 'column IV is read');
	pg_assert_same(array(1 => array(256, '5'), 2 => array(256, '6')), $read, 'the last column');
}

// -- rich text cells -----------------------------------------------------------

// A cell of styled text written in its own RSTRING record (Excel 5 and 95,
// and some other writers) rather than through the shared strings. The
// library does not know the record, so the cell read empty; PHPExcel and
// LibreOffice read its text.
function test_sheet_read_xls_rich_text_cell()
{
	$cells = array(
		sheet_read_xls_test_record(0xD6, pack('vvvvC', 0, 0, 16, 7, 0) . mb_convert_encoding('Ödeme X', 'ISO-8859-1', 'UTF-8') . pack('vvvvv', 2, 0, 1, 4, 2)),
		sheet_read_xls_test_record(0xD6, pack('vvvvC', 1, 0, 16, 5, 1) . mb_convert_encoding('Şubat', 'UTF-16LE', 'UTF-8') . pack('vvv', 1, 0, 1)),
	);
	$path = tempnam(sys_get_temp_dir(), 'pg_sheet_xls') . '.xls';
	file_put_contents($path, sheet_read_xls_test_ole(sheet_read_xls_test_book('', $cells)));
	list($read, $error) = sheet_read_xls_test_column($path);
	unlink($path);

	pg_assert_same('', $error, 'the file is read');
	pg_assert_same(array(1 => 'Ödeme X', 2 => 'Şubat'), $read, 'each rich text cell');
}
