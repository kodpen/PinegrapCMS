<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the page layouts naming their fields one by one print a field's
 * label as text: the View Order template, the rows a generated layout writes
 * and the starter site's custom form layouts. form_fields.label is plain
 * text, so markup typed into it must reach the page escaped.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_layout_label_escaping_view_order()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/templates/view_order.php');

	pg_assert_same(5, substr_count($source, '<?=h($field[\'label\'])?>'), 'every label through h()');
	pg_assert_same(0, preg_match('/<\?=\s*\$field\[\'label\'\]/', $source), 'a label printed raw');
}

function test_layout_label_escaping_generated_rows()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/generate_layout_content.php');

	pg_assert_same(6, substr_count($source, '<?=h(\' . $array_name . \'[\\\'\' . $field[\'id\'] . \'\\\'][\\\'label\\\'])?>'), 'every label through h()');
	pg_assert_same(0, substr_count($source, '[\\\'label\\\']?>'), 'a label printed raw');
}

function test_layout_label_escaping_starter_custom_forms()
{
	$raw = array();
	$found = 0;

	foreach (glob(PG_FUNCTIONS_DIR . '/data/backups/english_default/layouts/*.php') as $file) {
		$source = (string) file_get_contents($file);
		$found += preg_match_all('/<\?=h\(\$field\[\'\d+\'\]\[\'label\'\]\)\?>/', $source);

		if (preg_match('/<\?=\s*\$(?:shipping_)?field\[\'\d+\'\]\[\'label\'\]/', $source)) {
			$raw[] = basename($file);
		}
	}

	pg_assert_same(array(), $raw, 'layouts that print a label raw');
	pg_assert_same(54, $found, 'the labels of the starter layouts');
}
