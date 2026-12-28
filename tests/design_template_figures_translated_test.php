<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a figure a design template writes in its sample texts ("4.9",
 * "2,400+", "87%", "24/7") goes through lang(): each language writes a
 * decimal, a thousand and a percent its own way.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The figures written bare as a stat's value, an hours line or a beer's
// strength. A bound text's sample is replaced by the record's own value.
function design_template_figures_translated_bare($source)
{
	$figure = "'(?:24\/7|\d+\.\d%?(?: ?\/ ?5)?|\d{1,3}(?:,\d{3})+\+?|\d+%)'";
	preg_match_all("/(?:'(?:value|hours|abv)' *=> *|\\\$(?:stat|result)\()" . $figure . '/', $source, $found);

	$bare = $found[0];
	preg_match_all("/'strength' *=> *'\\d[^']*'/", $source, $found);

	return array_merge($bare, $found[0]);
}

function test_design_template_figures_are_translated()
{
	pg_assert_same(array("'value' => '4.9'"), design_template_figures_translated_bare("array('value' => '4.9'), array('value' => lang('4.9')), array('value' => '12')"), 'what is looked for');

	$folder = PG_FUNCTIONS_DIR . '/includes/design_templates';
	$files = array_merge(glob($folder . '/*.php'), glob($folder . '/*/*.php'));
	pg_assert_true(count($files) > 60, 'the templates are read');

	foreach ($files as $file) {
		pg_assert_same(array(), design_template_figures_translated_bare(file_get_contents($file)), substr($file, strlen($folder) + 1));
	}
}
