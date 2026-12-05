<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the CSV file the spreadsheet import door writes for the importers
 * (pg_sheet_import_csv() in includes/fn/sheet_import.php): a write that
 * fails (a full disk or quota) refuses the file instead of handing the
 * importer part of the sheet as if it were the whole. The workbooks are built
 * in the test; the full disk is a stream wrapper that takes a set number of
 * bytes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * A one-sheet .xlsx of the given rows of text, row 1 first.
 */
function sheet_import_csv_test_xlsx($rows)
{
	$path = tempnam(sys_get_temp_dir(), 'pg_sicsv') . '.xlsx';
	$rows_of = function () use ($rows) {
		foreach ($rows as $index => $texts) {
			$cells = array();

			foreach ($texts as $text) {
				$cells[] = array('t' => 's', 'v' => $text);
			}

			yield $index + 1 => $cells;
		}
	};

	pg_assert_true(pg_xlsx_write_book(array(array('name' => 'Sheet')), $rows_of, $path), 'the workbook is written');

	return $path;
}

/**
 * A file that takes $room bytes and then no more, as a full disk does.
 */
class Sheet_Import_Csv_Test_Full_Disk
{
	/** @var int bytes the disk still takes */
	public static $room = 0;

	/** @var string what was written */
	public static $written = '';

	/** @var resource|null */
	public $context;

	public function stream_open($path, $mode, $options, &$opened)
	{
		self::$written = '';

		return true;
	}

	public function stream_write($data)
	{
		$take = max(0, min(strlen($data), self::$room - strlen(self::$written)));
		self::$written .= substr($data, 0, $take);

		return $take;
	}

	public function stream_truncate($size)
	{
		self::$written = substr(self::$written, 0, $size);

		return true;
	}

	public function stream_close()
	{
	}
}

function test_sheet_import_csv_a_failed_write_refuses_the_file()
{
	$rows = array(array('email_address', 'first_name'));

	for ($row = 2; $row <= 200; $row++) {
		$rows[] = array('person' . $row . '@example.com', 'Name ' . $row);
	}

	$path = sheet_import_csv_test_xlsx($rows);
	stream_wrapper_register('pgsheetfull', 'Sheet_Import_Csv_Test_Full_Disk');

	// Room for the heading and a few rows: the disk fills part way through.
	Sheet_Import_Csv_Test_Full_Disk::$room = 300;
	$made = pg_sheet_import_csv($path, 'xlsx', 0, 'pgsheetfull://csv', $error);
	$partial = Sheet_Import_Csv_Test_Full_Disk::$written;

	// Room for all of it: the same sheet is written whole.
	Sheet_Import_Csv_Test_Full_Disk::$room = 1000000;
	$whole = pg_sheet_import_csv($path, 'xlsx', 0, 'pgsheetfull://csv', $whole_error);
	$lines = substr_count(Sheet_Import_Csv_Test_Full_Disk::$written, "\n");

	stream_wrapper_unregister('pgsheetfull');
	@unlink($path);

	pg_assert_false($made, 'a sheet the disk could not take is refused');
	pg_assert_same('read', $error, 'with the importers\' "could not be read"');
	pg_assert_same('', $partial, 'and the part written is emptied');
	pg_assert_true($whole, 'a disk with room takes the sheet (' . $whole_error . ')');
	pg_assert_same(200, $lines, 'every row and the heading');
}
