<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Names in a language's own alphabet: the order the shop lists them in, and
 * the panel's filter boxes typed without the marks.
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

// Names are sorted in the language's own alphabet.
function test_language_alphabet_names_are_sorted_in_the_languages_own()
{
	pg_assert_same('utf8mb4_czech_ci', pg_language_collation('cs', 'utf8mb4'));
	pg_assert_same('utf8_polish_ci', pg_language_collation('pl', 'utf8'));
	pg_assert_same('', pg_language_collation('en', 'utf8mb4'));
	pg_assert_same('', pg_language_collation('uk', 'utf8mb4'));
	pg_assert_same('', pg_language_collation('cs', ''));
	pg_assert_same(array('sql' => 'CONVERT(products.short_description USING utf8mb4) COLLATE utf8mb4_czech_ci ASC', 'xref' => false),
		pg_catalog_listing_sort_sql('name', 'ASC', 12, false, 'products.price', 'utf8mb4_czech_ci'));
	pg_assert_same(array('sql' => 'products.short_description ASC', 'xref' => false), pg_catalog_listing_sort_sql('name', 'ASC', 12, false));
}

// The panel's filter boxes read the marks of every alphabet.
function test_language_alphabet_the_panels_filter_boxes_read_the_marks()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	pg_assert_true(preg_match('/^window\.pgFoldTR = function \(s\) \{.*?^\};$/ms', $source, $m) === 1);
	$code = 1;
	$out = array();
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgfold');
	file_put_contents($file, 'var window = {};' . "\n" . $m[0] . "\nconsole.log(JSON.stringify("
		. json_encode(array('Řezník', 'Țăranu', 'Ţăranu', 'Άννα', 'İstanbul', 'Işık', '김치')) . '.map(window.pgFoldTR)));');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out);
	unlink($file);

	pg_assert_same(array('reznik', 'taranu', 'taranu', 'αννα', 'istanbul', 'isik', '김치'),
		json_decode(implode("\n", $out), true));
}
