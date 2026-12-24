<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the quantity the ERP document editor's preview reads:
 * parseQuantity() (assets/js/erp_invoice_editor.js) reads a typed quantity
 * as the save does (erp_quantity_in()), a weight under one kilo included.
 * The function runs here under Node.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');

// parseQuantity() over each text, with the store's decimal comma on or off;
// null without Node.
function erp_editor_quantity_test_read(array $texts, $comma)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/erp_invoice_editor.js');

	if (!function_exists('exec') || !preg_match('/\n    function parseQuantity\(raw\) \{.*?\n    }\n/s', $source, $match)) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = (string) @tempnam(sys_get_temp_dir(), 'pgqty');
	file_put_contents($file, 'var decimalComma = ' . ($comma ? 'true' : 'false') . ";\n" . $match[0]
		. 'console.log(JSON.stringify(' . json_encode($texts) . '.map(parseQuantity)));' . "\n");
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	return json_decode(implode("\n", $out), true);
}

function test_erp_editor_quantity_reads_a_weight_as_the_save_does()
{
	$cases = array('0,385' => 0.385, ',385' => 0.385, '1234,385' => 1234.385, '0.385' => 0.385, '1,62' => 1.62, '1.234,5' => 1234.5);

	foreach (array(true, false) as $comma) {
		$read = erp_editor_quantity_test_read(array_map('strval', array_keys($cases)), $comma);

		if ($read === null) {
			return;
		}

		foreach (array_values($cases) as $i => $expected) {
			$text = (string) array_keys($cases)[$i];
			pg_assert_same($expected, erp_quantity_in($text), 'the save reads ' . $text);
			pg_assert_same($expected, (float) $read[$i], 'the editor reads ' . $text . ($comma ? ' on a comma store' : ' on a point store'));
		}
	}
}

function test_erp_editor_quantity_still_groups_where_the_store_writes_a_point()
{
	$comma = erp_editor_quantity_test_read(array('1,500'), true);
	$point = erp_editor_quantity_test_read(array('1,500', '1,500,000'), false);

	if (($comma === null) || ($point === null)) {
		return;
	}

	pg_assert_same(1.5, (float) $comma[0]);
	pg_assert_same(1500.0, (float) $point[0]);
	pg_assert_same(1500000.0, (float) $point[1]);
}
