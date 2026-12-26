<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Label Designer (assets/js/backend.src.js) names an element's place and
 * size with words, each different from the others in every panel language:
 * as single letters two of them were the same in Turkish.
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

function test_label_designer_place_and_size_names()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	$output = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/output.php');
	$names = array('x' => 'Left (mm)', 'y' => 'Top (mm)', 'width' => 'Width (mm)', 'height' => 'Height (mm)');

	foreach ($names as $property => $name) {
		pg_assert_contains("this._fieldRow(pgLang('" . $name . "'), 'number', el." . $property . ',', $source, $property . ' has its name');
		// pgLang() knows only the words the panel's head hands to the page.
		pg_assert_contains("'" . $name . "' => lang('" . $name . "')", $output, $name . ' is handed to the page');
	}

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/local/*', GLOB_ONLYDIR) as $folder) {
		$shown = array();

		foreach ($names as $name) {
			$shard = json_decode((string) file_get_contents($folder . '/' . strtolower($name[0]) . '.json'), true);
			$shown[] = $shard[$name] ?? $name;
		}

		pg_assert_same(4, count(array_unique($shown)), basename($folder) . ': ' . implode(', ', $shown));

		foreach (array('x', 'y', 'w', 'h') as $letter) {
			$shard = json_decode((string) file_get_contents($folder . '/' . $letter . '.json'), true);
			pg_assert_false(isset($shard[strtoupper($letter) . ' (mm)']), basename($folder) . ' keeps no retired key');
		}
	}
}
