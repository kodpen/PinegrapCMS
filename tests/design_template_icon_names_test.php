<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that every Bootstrap Icons name the design templates
 * (includes/design_templates/) and the designer's scripts
 * (assets/js/style_designer*.js) write is in the shipped font's
 * stylesheet: a name the font lacks draws an empty place.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The icon names the shipped stylesheet draws, name => true.
function _test_icon_names_shipped()
{
	$css = file_get_contents(PG_FUNCTIONS_DIR . '/assets/fonts/bootstrap-icons/bootstrap-icons.css');
	preg_match_all('/\.(bi-[a-z0-9-]+)::before/', $css, $m);

	return array_fill_keys($m[1], true);
}

// The template sources and the designer's scripts, as path => text.
function _test_icon_names_sources()
{
	$sources = array();
	$root = PG_FUNCTIONS_DIR . '/includes/design_templates';
	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
		if ($file->getExtension() === 'php') {
			$sources[substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1)] = file_get_contents($file->getPathname());
		}
	}
	foreach (glob(PG_FUNCTIONS_DIR . '/assets/js/style_designer*.js') as $path) {
		if (substr($path, -7) !== '.min.js') {
			// The example in the icon field's empty box is no icon.
			$sources['assets/js/' . basename($path)] = str_replace('bi-icon-name', '', file_get_contents($path));
		}
	}
	ksort($sources);

	return $sources;
}

function test_template_icon_names_are_in_the_shipped_font()
{
	$shipped = _test_icon_names_shipped();
	pg_assert_true(count($shipped) > 1000, 'the stylesheet was read');
	$sources = _test_icon_names_sources();
	$read = 0;
	$missing = array();
	foreach ($sources as $path => $source) {
		// A name starts its own word, so "abi-" or "x-bi-" is not one, and
		// one a script puts together ('bi-chevron-' + side) is not whole.
		preg_match_all('/(?<![A-Za-z0-9_-])bi-[a-z0-9-]*[a-z0-9](?![a-z0-9-])/', $source, $m);
		$read += count($m[0]);
		foreach (array_unique($m[0]) as $name) {
			if (!isset($shipped[$name])) {
				$missing[] = $path . ': ' . $name;
			}
		}
	}
	pg_assert_true($read > 5000, 'the templates and blocks were read');
	pg_assert_same(array(), $missing, 'every icon is in the shipped font');
}
