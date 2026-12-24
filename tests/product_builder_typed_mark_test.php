<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A SKU or name typed into a variant row of Add Product stays through every
 * drawing of the table (assets/js/product_builder.js): variantRow() draws
 * it from the kept values, but the next drawing asks the row itself whether
 * it was typed, so the drawn row has to carry the mark again.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_product_builder_typed_mark_survives_a_drawing()
{
	$builder = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/product_builder.js');
	$from = (int) strpos($builder, 'function renderMatrix()');
	$draw = substr($builder, $from, (int) strpos($builder, '- preview */', $from) - $from);

	$drawn = strpos($draw, "$('#pg_pb_matrix').html(html);");
	$marked = strpos($draw, "$(this).data('touched', (typedValues[$(this).attr('data-combo-key')] || {}).touched === true);");

	pg_assert_true($drawn !== false);
	pg_assert_true(($marked !== false) && ($marked > $drawn), 'the mark is put back on the rows just drawn');
	pg_assert_contains("touched:            \$row.data('touched') === true", $builder, 'the next drawing reads it from the row');
}
