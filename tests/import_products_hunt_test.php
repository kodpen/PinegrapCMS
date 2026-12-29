<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Import Products, the faults of its bug hunt: a row read whole whatever its
 * length, a converted spreadsheet cell ending in a backslash, a contact group
 * the importing user cannot reach, a product code with spaces around it, a
 * row without a name, and a .xlsx written without cell references.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/import_products_f.php');

// The rows the importer reads from a file holding $bytes.
function import_products_hunt_test_rows($bytes, $separator = ',')
{
	$path = tempnam(sys_get_temp_dir(), 'pgimp');
	file_put_contents($path, $bytes);
	$handle = fopen($path, 'r');
	$rows = array();

	while (($row = pg_products_import_read_row($handle, $separator)) !== false) {
		$rows[] = $row;
	}

	fclose($handle);
	unlink($path);

	return $rows;
}

// A description longer than 100,000 bytes (the CSV export never cuts one) is
// read whole, in its own row: the old line limit cut it there and read the
// rest of the line as a new product.
function test_products_import_reads_a_long_row_whole()
{
	$long = str_repeat('<p>x</p>', 20000);
	$rows = import_products_hunt_test_rows("name,full_description,price\nA1,\"" . $long . "\",\"12,50\"\nB2,short,3\n");

	pg_assert_same(3, count($rows), 'three rows');
	pg_assert_same(array('A1', $long, '12,50'), $rows[1], 'the long row whole');
	pg_assert_same(array('B2', 'short', '3'), $rows[2], 'the next row');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/import_products.php');
	pg_assert_same(0, substr_count($source, 'fgetcsv($handle, 100000'), 'no line limit in the importer');
	pg_assert_contains('$columns = pg_products_import_read_row($handle, $separator);', $source, 'the headings are read through the helper');
	pg_assert_contains('while ($row = pg_products_import_read_row($handle, $separator)) {', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/product_import_run.php'), 'and the rows');
}

// A spreadsheet cell ending in a backslash (a Windows path, an escaped text)
// keeps its row's columns in place once converted: written with fputcsv()
// its closing quote was taken as escaped, and the next cell (the price)
// was swallowed into it.
function test_products_import_converted_cell_ending_in_a_backslash()
{
	$path = tempnam(sys_get_temp_dir(), 'pgimp');
	$handle = fopen($path, 'w');
	pg_products_import_write_row($handle, array('name', 'details', 'price'));
	pg_products_import_write_row($handle, array('A1', 'files in C:\\temp\\', '12,50'));
	pg_products_import_write_row($handle, array('B2', 'say \\"hi\\"', '3'));
	fclose($handle);

	$rows = import_products_hunt_test_rows((string) file_get_contents($path));
	unlink($path);

	pg_assert_same(array('A1', 'files in C:\\temp\\', '12,50'), $rows[1], 'trailing backslash');
	pg_assert_same(array('B2', 'say \\"hi\\"', '3'), $rows[2], 'backslash before a quote');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/import_products_f.php');
	pg_assert_same(0, substr_count($source, 'fputcsv($handle'), 'both converters write through the helper');
}

// A user of the User role who manages commerce imports a product into a
// contact group only when they can reach it, as Edit Product allows
// (pg_pb_validate_product_post()): before, the file's contact_group_id was
// written whatever group it named, and buyers went into that group.
function test_products_import_refuses_a_contact_group_out_of_reach()
{
	$asked = array();
	$may = function ($group_id) use (&$asked) {
		$asked[] = $group_id;
		return $group_id === '7';
	};

	pg_assert_same(true, pg_products_import_contact_group_refused(3, '9', '', $may), 'a group out of reach');
	pg_assert_same(true, pg_products_import_contact_group_refused(3, ' 9 ', '7', $may), 'moved to a group out of reach');
	pg_assert_same(false, pg_products_import_contact_group_refused(3, '7', '', $may), 'a group in reach');
	pg_assert_same(false, pg_products_import_contact_group_refused(3, '9', '9', $may), 'the group it already has');
	pg_assert_same(false, pg_products_import_contact_group_refused(3, '', '9', $may), 'an empty cell leaves it as stored');
	pg_assert_same(false, pg_products_import_contact_group_refused(3, '0', '9', $may), 'none takes it off');
	pg_assert_same(false, pg_products_import_contact_group_refused(2, '9', '', $may), 'a Manager reaches every group');
	pg_assert_same(array('9', '9', '7'), $asked, 'asked only when it matters');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/import_products.php');
	pg_assert_same(2, substr_count($source, 'pg_products_import_contact_group_refused($user[\'role\']'), 'checked before an update and an insert');
	pg_assert_contains('because they name a contact group you have no access to: {var:1}.', $source, 'the rows are named');
}

// A product code with spaces around it (" KALEM-01" from a hand-edited file)
// finds the product the screens stored trimmed: read as it stood, it matched
// none and a second product was created under the spaced code.
function test_products_import_trims_the_product_code()
{
	pg_assert_same('KALEM-01', pg_products_import_row_name(array('x', ' KALEM-01 '), 1), 'trimmed');
	pg_assert_same("KALEM-01", pg_products_import_row_name(array("\tKALEM-01\r"), 0), 'tabs and returns');
	pg_assert_same('0', pg_products_import_row_name(array('0'), 0), 'a code of 0 is a code');
	pg_assert_same('', pg_products_import_row_name(array('   '), 0), 'spaces alone are none');
	pg_assert_same('', pg_products_import_row_name(array('a'), 3), 'a short row');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/import_products.php');
	pg_assert_contains('$row[$name_key] = pg_products_import_row_name($row, $name_key);', $source, 'the loop reads the code trimmed');
	pg_assert_contains("if (\$row[\$name_key] !== '') {", $source, 'and keeps a row of code 0');
}

// A row with cells but no product code is named in the result: it was
// skipped without a word, so the result read as if the whole file was in.
// A row of empty cells (what a spreadsheet leaves) is no row.
function test_products_import_names_a_row_without_a_code()
{
	pg_assert_same(true, pg_products_import_row_has_text(array('', '12,50', '')), 'a price alone');
	pg_assert_same(false, pg_products_import_row_has_text(array('', ' ', "\t")), 'blank cells');
	pg_assert_same(false, pg_products_import_row_has_text(array(null)), 'an empty line');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/import_products.php');
	pg_assert_contains('if (pg_products_import_row_has_text(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/product_import_run.php'), 'the rows kept hold something');
	pg_assert_contains('$rows_no_name[] = $row_number;', $source, 'and one without a code is listed');
	pg_assert_contains('because their name (the product ID / SKU) is empty: {var:1}.', $source, 'the rows are named');
}

// A .xlsx in $dir whose sheet holds $rows_xml (the <row> elements).
function import_products_hunt_test_xlsx($dir, $rows_xml)
{
	$path = $dir . '/products.xlsx';
	$main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
	$zip = new ZipArchive();
	$zip->open($path, ZipArchive::CREATE);
	$zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="' . $main . '" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Products" sheetId="1" r:id="rId1"/></sheets></workbook>');
	$zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
	$zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="' . $main . '"><sheetData>' . $rows_xml . '</sheetData></worksheet>');
	$zip->close();

	return $path;
}

// A .xlsx written without cell references (the attribute is optional, and
// some tools leave it out) reads each cell in the column after the last:
// before, every cell was put in the first column, so the heading row came
// out as one heading and the file was refused for having no name column.
// A reference past the sheet reader's last column refuses the file rather
// than filling a row of millions of cells.
function test_products_import_xlsx_cells_without_references()
{
	if (!class_exists('ZipArchive') || !class_exists('XMLReader')) {
		return;
	}

	$dir = sys_get_temp_dir() . '/pg_products_import_hunt_' . bin2hex(random_bytes(4));
	mkdir($dir);

	$path = import_products_hunt_test_xlsx($dir,
		'<row><c t="inlineStr"><is><t>name</t></is></c><c t="inlineStr"><is><t>price</t></is></c><c t="inlineStr"><is><t>code</t></is></c></row>'
		. '<row><c t="inlineStr"><is><t>A1</t></is></c><c><v>12.5</v></c><c r="C2" t="inlineStr"><is><t>X</t></is></c></row>'
		. '<row><c r="B3"><v>3</v></c><c t="inlineStr"><is><t>Y</t></is></c></row>');

	$error = '';
	$csv_path = pg_products_import_to_csv($path, 'products.xlsx', $error);
	$rows = ($csv_path !== '') ? import_products_hunt_test_rows((string) file_get_contents($csv_path)) : array();

	if ($csv_path !== '') {
		unlink($csv_path);
	}

	unlink($path);

	pg_assert_same('', $error, 'read');
	pg_assert_same(array(
		array('name', 'price', 'code'),
		array('A1', '12.5', 'X'),
		array('', '3', 'Y'),
	), $rows, 'each cell in its column');

	$path = import_products_hunt_test_xlsx($dir, '<row><c r="ZZZZZZ1" t="inlineStr"><is><t>name</t></is></c></row>');
	$csv_path = pg_products_import_to_csv($path, 'products.xlsx', $error);
	unlink($path);
	rmdir($dir);

	pg_assert_same('', $csv_path, 'a column past the last refuses the file');
	pg_assert_same(lang('The file could not be read.'), $error, 'with the reader text');
}

// A minimum above the maximum, a default outside them or a quantity that is
// no whole number is refused by the product screen, the API and the
// Workspace: the file stored it, and nobody could buy the product.
function test_products_import_refuses_quantities_the_screen_refuses()
{
	require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
	$at = array('minimum_quantity' => 1, 'maximum_quantity' => 2, 'default_quantity' => 3);
	$problem = function ($cells, $stored = array(), $positions = null) use ($at) {
		return pg_products_import_quantities_problem(array_merge(array('A1'), $cells), ($positions === null) ? $at : $positions, $stored);
	};
	$stored = array('minimum_quantity' => '2', 'maximum_quantity' => '5', 'default_quantity' => null);

	pg_assert_true($problem(array('9', '3', '')) !== '', 'a new product, minimum above maximum');
	pg_assert_true($problem(array('2', '5', '6')) !== '', 'a default above the maximum');
	pg_assert_true($problem(array('-3', '', '')) !== '', 'no whole number');
	pg_assert_same('', $problem(array('3', '9', '4')), 'quantities that fit');
	pg_assert_same('', $problem(array('5', '', '')), 'a minimum alone');
	pg_assert_same('', $problem(array('9', '0', '')), 'a maximum of 0 is none');
	pg_assert_same('', $problem(array('', '', '')), 'empty cells');

	pg_assert_true($problem(array('9', '', ''), $stored) !== '', 'against the maximum the product has');
	pg_assert_true($problem(array('9'), $stored, array('minimum_quantity' => 1)) !== '', 'a file without the other columns');
	pg_assert_same('', $problem(array('9', '12', ''), $stored), 'both changed');
	pg_assert_same('', $problem(array('9', '3', ''), array('minimum_quantity' => '9', 'maximum_quantity' => '3')), 'what it has already keeps no other change out');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/import_products.php');
	pg_assert_contains('pg_products_import_quantities_problem($row, $quantity_positions, $row_2)', $source, 'asked for an update');
	pg_assert_contains('pg_products_import_quantities_problem($row, $quantity_positions)', $source, 'and for a new product');
}
