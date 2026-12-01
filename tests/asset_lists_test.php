<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the list files of the minified scripts and stylesheets
 * (includes/fn/asset_lists.php, includes/asset_lists/).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_asset_list_parse_reads_one_source_a_line()
{
	$text = "# assets/js/x.min.js\r\n# Why the order.\n\n  assets/js/a.js  \nassets/js/b.js\r\n\n# a note between\nassets/js/c.js";

	pg_assert_same(array('assets/js/a.js', 'assets/js/b.js', 'assets/js/c.js'), pg_asset_list_parse($text));
	pg_assert_same(array(), pg_asset_list_parse(''), 'an empty file');
	pg_assert_same(array(), pg_asset_list_parse("# only a comment\n"), 'only comments');
}

function test_asset_lists_files_name_their_bundles()
{
	foreach (array('js', 'css') as $kind) {
		$files = glob(PG_FUNCTIONS_DIR . '/includes/asset_lists/' . $kind . '/*');
		pg_assert_true(count($files) > 0, "$kind lists exist");

		foreach ($files as $path) {
			$name = basename($path);
			pg_assert_true((bool) preg_match('/^[a-z0-9_]+\.txt$/', $name), "$kind/$name is read (lower case, .txt)");
			pg_assert_true(count(pg_asset_list_parse(file_get_contents($path))) > 0, "$kind/$name names a source");
		}
	}

	foreach (array_keys(pg_asset_lists('js')) as $name) {
		pg_assert_true(strpos($name, 'style_designer') !== 0, "$name: the designer's bundles are worked out in pg_js_bundles(), not listed");
	}

	foreach (pg_asset_lists('css') as $name => $sources) {
		pg_assert_same(1, count($sources), "css/$name.txt: one source a stylesheet");
	}
}

function test_asset_lists_build_the_bundles()
{
	$js = pg_js_bundles();
	pg_assert_same(pg_asset_lists('js')['workspace'], $js['assets/js/workspace.min.js'], 'a list file is its bundle');
	pg_assert_same('assets/js/workspace.js', end($js['assets/js/workspace.min.js']), 'in its order');
	pg_assert_same(array('assets/js/backend.src.js'), $js['assets/js/backend.min.js']);
	pg_assert_true(isset($js['assets/js/style_designer.min.js']), 'the designer is added');

	$css = pg_css_bundles();
	pg_assert_same('assets/css/backend.src.css', $css['assets/css/backend.min.css']);
}
