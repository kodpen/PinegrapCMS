<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a line of the counter's cart (Create Order) tells the person at the
 * till about its product (local_sale_line_notes_html()): the day a pre-order
 * ships from, as nobody at the till can hand it over, a product form the till
 * does not fill in, and that several pieces of a membership are the customer's
 * own.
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

// A firm pays the yearly fee of twenty people: one line of twenty gives its
// contact twenty years and nobody else a day.
function test_counter_sale_line_notes_name_whose_several_pieces_of_access_are()
{
	$dues = array('product_id' => '35', 'quantity' => '20', 'membership_renewal' => '365', 'grant_private_access' => '1', 'private_folder' => '0', 'private_days' => '0');
	$said = local_sale_line_notes_html($dues, array());

	pg_assert_same('<span class="pg-sale-psub">' . h(lang(array('string' => '{var:1} × {var:2} days of membership, all for this one customer', 'vars' => array('20', '365')))) . '</span>', $said);
	pg_assert_same('', local_sale_line_notes_html(array('quantity' => '1') + $dues, array()), 'one piece is one member');
	pg_assert_same('', local_sale_line_notes_html(array('membership_renewal' => '0') + $dues, array()), 'a start page alone gives no days');

	$folder = array('private_folder' => '9', 'private_days' => '30', 'membership_renewal' => '0') + $dues;
	pg_assert_same('<span class="pg-sale-psub">' . h(lang(array('string' => '{var:1} × {var:2} days of access, all for this one customer', 'vars' => array('20', '30')))) . '</span>', local_sale_line_notes_html($folder, array()));
	pg_assert_contains('p.grant_private_access, p.private_folder, p.private_days, p.membership_renewal', pg_test_function_text('includes/local_sale.php', 'local_sale_lines'), 'the cart reads them');
}

function test_counter_sale_line_notes_stand_on_the_cart()
{
	$rows = pg_test_function_text('includes/local_sale.php', 'local_sale_render_rows');

	pg_assert_contains("pg_preorder_labels(array_column(\$lines, 'product_id'), false)", $rows, 'one read for the whole cart');
	pg_assert_contains('local_sale_line_notes_html($line, $preorders)', $rows);
}
