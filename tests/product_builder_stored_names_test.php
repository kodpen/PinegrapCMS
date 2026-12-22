<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the stored names Create Product and Edit Product print: each is
 * escaped, and a long one stays inside its card.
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

function test_product_builder_membership_group_name_is_escaped()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/product_builder.php');

	pg_assert_contains("'vars'   => array(h(\$membership_contact_group_name))", $source);
}

function test_product_builder_barcode_script_keeps_a_name_from_closing_it()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/product_builder.php');
	$start = strpos($source, 'window._pgBarcodeOpts = {');
	$block = substr($source, (int) $start, (int) strpos($source, '</script>', (int) $start) - (int) $start);

	pg_assert_contains('shortDescription', $block);
	pg_assert_same(substr_count($block, 'json_encode('), substr_count($block, ', JSON_HEX_TAG)'));
}

function test_product_builder_option_chip_wraps_a_long_label()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/product_builder.php');
	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');
	$rule = preg_match('/\.pg-pb-option \+ \.btn \{([^}]*)\}/', $css, $match) ? $match[1] : '';

	foreach (array('max-width: 100%', 'border-radius: 1rem', 'white-space: normal', 'overflow-wrap: anywhere') as $declaration) {
		pg_assert_contains($declaration, $rule);
	}

	// The utility would beat the rule's radius.
	pg_assert_contains('<label class="btn btn-sm btn-outline theme-primary" for="pg_pb_opt_', $source);
}

function test_product_builder_variant_parts_wrap_a_long_label()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/product_builder.php');
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/product_builder.js');

	foreach (array('.pg-pb-pr-option > .input-group-text:first-child', '#pg_pb_combo_preview .badge') as $selector) {
		$rule = preg_match('/' . preg_quote($selector, '/') . ' \{([^}]*)\}/', $source, $match) ? $match[1] : '';
		pg_assert_contains('white-space: normal', $rule, $selector);
		pg_assert_contains('overflow-wrap: anywhere', $rule, $selector);
	}

	pg_assert_contains("<span class=\"fw-semibold text-break\">' + esc(comboLabel(combo))", $js);
}
