<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Create Product after a refused save (assets/js/product_builder.js): the
 * submit keeps what only the script draws in #pg_pb_kept, and the page opened
 * again through Back reads it. readKept() runs in Node; skipped where Node
 * cannot run.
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

// A screen opened anew has an empty field: nothing of another product.
function test_product_builder_back_reads_only_a_whole_kept_state()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/product_builder.js');

	pg_assert_same(1, preg_match('/function readKept\(text\) \{.*?\n    \}\n/s', $source, $match), 'product_builder.js defines readKept(text)');

	$out = array();
	$code = 1;

	if (function_exists('exec')) {
		@exec('node --version 2>&1', $out, $code);
	}

	$file = ($code === 0) ? @tempnam(sys_get_temp_dir(), 'pgkept') : false;

	if ($file === false) {
		return;
	}

	$whole = '{"cards":[{"id":"1","fallback":"","options":["2"]}],"rules":{},"rows":{},"recurring":{},"pictures":[{"value":"a.jpg"}],"bundle":[]}';
	$texts = array('', '{', 'null', '5', '{"cards":{}}', '{"cards":[],"rules":{},"rows":{},"recurring":{}}', $whole);

	file_put_contents($file, $match[0] . "\nvar texts = " . json_encode($texts) . ";\n"
		. 'console.log(JSON.stringify([readKept(undefined)].concat(texts.map(readKept))));');
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));
	pg_assert_same(
		array(null, null, null, null, null, null, null, json_decode($whole, true)),
		json_decode(implode("\n", $out), true),
		'only a whole kept state is read');
}

// Chromium gives a hidden input no value back, and it fills the other fields
// after the scripts have run, before pageshow.
function test_product_builder_back_field_is_one_the_browser_gives_back()
{
	$screen = pg_test_read_source(PG_FUNCTIONS_DIR . '/product_builder.php');
	$script = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/product_builder.js');

	pg_assert_true(strpos($screen, '<textarea id="pg_pb_kept" hidden></textarea>') !== false, 'the kept state stands in a hidden textarea without a name');
	pg_assert_true(strpos($script, "\$('#pg_pb_kept').val(JSON.stringify(keptState()))") !== false, 'the submit writes it');
	pg_assert_true((bool) preg_match("/addEventListener\('pageshow'.*?readKept\(/s", $script), 'pageshow reads it');
}

// Hidden inputs a script made are not given back either: the pictures chosen
// and the products added to the bundle go into the same field.
function test_product_builder_back_keeps_pictures_and_bundle_rows()
{
	$script = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/product_builder.js');
	$bundle = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/product_bundle.js');

	pg_assert_same(1, preg_match("/addEventListener\('pageshow'.*?\n    \}\);/s", $script, $match), 'product_builder.js listens to pageshow');
	pg_assert_true(strpos($match[0], 'takeKeptPictures(') !== false, 'the pictures come back');
	pg_assert_true(strpos($match[0], 'pgBundleCard.put(') !== false, 'the bundle rows come back');
	pg_assert_true(strpos($bundle, 'window.pgBundleCard = {') !== false, 'product_bundle.js gives and takes its rows');
}
