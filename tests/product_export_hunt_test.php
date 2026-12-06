<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The product export (export_products_f.php): text the workbook cannot hold,
 * submit form values whose form field was deleted, and how the workbook
 * download fails.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/export_products_f.php');

function product_export_hunt_test_source()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/export_products_f.php');
}

function test_product_export_xml_scrubs_bytes_that_are_no_utf8()
{
	// A Latin-1 byte and a letter cut in half: XML with either is no XML.
	$text = pg_products_export_xml("Caf\xE9 \xC3 ok");

	pg_assert_same(1, preg_match('//u', $text), 'valid UTF-8');
	pg_assert_contains('Caf', $text);
	pg_assert_contains(' ok', $text);
}

function test_product_export_xml_drops_the_two_noncharacters()
{
	// U+FFFE and U+FFFF are UTF-8 that XML 1.0 refuses.
	pg_assert_same('ab', pg_products_export_xml("a\xEF\xBF\xBEb\xEF\xBF\xBF"));
	pg_assert_same('Çay &amp; şeker', pg_products_export_xml('Çay & şeker'), 'letters and escapes stay');
}

function test_product_export_sheet_is_xml_whatever_the_text()
{
	$path = tempnam(sys_get_temp_dir(), 'pgsheet');
	$table = array(
		'headings' => array('name', 'full_description'),
		'rows' => array(array("Caf\xE9", "x\xEF\xBF\xBEy\x0B")));

	pg_assert_true(pg_products_export_sheet($table, $path), 'written');

	$previous = libxml_use_internal_errors(true);
	$xml = simplexml_load_string((string) file_get_contents($path));
	libxml_use_internal_errors($previous);
	unlink($path);

	pg_assert_true($xml !== false, 'the worksheet parses');
}

function test_product_export_submit_form_fields_leave_out_a_deleted_field()
{
	// The value of a form field that was deleted has no name left (the LEFT
	// JOIN gives NULL): it made a nameless sfc_ column the import ignores.
	$fields = pg_products_export_submit_form_fields(array(
		array('product_id' => '1', 'action' => 'create', 'value' => 'a', 'name' => 'email'),
		array('product_id' => '1', 'action' => 'create', 'value' => 'b', 'name' => null),
		array('product_id' => '2', 'action' => 'update', 'value' => 'c', 'name' => ''),
		array('product_id' => '2', 'action' => 'update', 'value' => 'd', 'name' => 'city')));

	pg_assert_same(array('email'), $fields['create']);
	pg_assert_same(array('city'), $fields['update']);
	pg_assert_same(array(1 => array('create' => array('email' => 'a')), 2 => array('update' => array('city' => 'd'))), $fields['by_product']);
}

function test_product_export_submit_form_fields_keep_names_numbers_would_merge()
{
	// "1" and "01" are two fields; a loose in_array() took them for one.
	$fields = pg_products_export_submit_form_fields(array(
		array('product_id' => '1', 'action' => 'create', 'value' => 'a', 'name' => '1'),
		array('product_id' => '2', 'action' => 'create', 'value' => 'b', 'name' => '01')));

	pg_assert_same(array('1', '01'), $fields['create']);
}

function test_product_export_workbook_failures_say_what_failed()
{
	// The download's failures said "The file could not be read.", the
	// import's words, on an export that reads no file.
	$source = product_export_hunt_test_source();
	$body = substr($source, strpos($source, 'function pg_products_export_xlsx'));

	pg_assert_same(false, strpos($body, "lang('The file could not be read.')"), 'no import message');
	pg_assert_contains("lang('This server cannot create zip archives (the zip extension is missing).')", $body);
	pg_assert_contains("lang('The export file could not be created. Please try again.')", $body);
}

function test_product_export_workbook_checks_the_zip_was_written()
{
	// close() is where ZipArchive writes the file; a full disk there sent a
	// Content-Length of nothing and a broken workbook.
	$source = product_export_hunt_test_source();
	$body = substr($source, strpos($source, 'function pg_products_export_xlsx'));

	pg_assert_contains('$zip->close() !== true', $body);
	pg_assert_contains('pg_products_export_xlsx_fail(', $body);
}
