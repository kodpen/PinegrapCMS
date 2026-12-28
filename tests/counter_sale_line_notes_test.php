<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a line of the counter's cart (Create Order) tells the person at the
 * till about its product (local_sale_line_notes_html()): the day a pre-order
 * ships from, as nobody at the till can hand it over, and a product form the
 * till does not fill in.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/function_text.php');
require_once(PG_FUNCTIONS_DIR . '/includes/local_sale.php');

function test_counter_sale_line_notes_name_the_day_of_a_preorder()
{
	$labels = array(76 => 'Pre-order, ships from <April>');

	pg_assert_same('<span class="pg-sale-psub">Pre-order, ships from &lt;April&gt;</span>', local_sale_line_notes_html(array('product_id' => '76'), $labels));
	pg_assert_same('', local_sale_line_notes_html(array('product_id' => '77', 'form' => '0'), $labels), 'bottles in the shop');
}

// The bottles ask the buyer's age on the site.
function test_counter_sale_line_notes_name_a_form_left_unasked()
{
	$note = '<span class="pg-sale-psub">' . h(lang('Has a product form, which is not filled in here.')) . '</span>';

	pg_assert_same($note, local_sale_line_notes_html(array('product_id' => '77', 'form' => '1'), array()));
	pg_assert_same('<span class="pg-sale-psub">Pre-order</span>' . $note, local_sale_line_notes_html(array('product_id' => '76', 'form' => '1'), array(76 => 'Pre-order')), 'both');
	pg_assert_contains('p.selection_type, p.form,', pg_test_function_text('includes/local_sale.php', 'local_sale_lines'), 'the cart reads it');
}

function test_counter_sale_line_notes_stand_on_the_cart()
{
	$rows = pg_test_function_text('includes/local_sale.php', 'local_sale_render_rows');

	pg_assert_contains("pg_preorder_labels(array_column(\$lines, 'product_id'), false)", $rows, 'one read for the whole cart');
	pg_assert_contains('local_sale_line_notes_html($line, $preorders)', $rows);
}
