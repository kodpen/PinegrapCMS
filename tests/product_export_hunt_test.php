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
