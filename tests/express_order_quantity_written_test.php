<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what follows a quantity the express order page writes
 * (pg_express_order_quantity_steps() in includes/fn/widgets_express_order.php,
 * run by express_order.php): a lowered line drops the File Upload answers and
 * gift card recipients of the units it no longer holds, and a recipient that
 * already has an address and a method is charged shipping for what it now
 * holds, as the cart pages do.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_express_order_quantity_lowered_drops_the_units_above()
{
	pg_assert_same(array('drop_units'), pg_express_order_quantity_steps(5, 2, 0, 0), 'lowered, no recipient');
	pg_assert_same(array(), pg_express_order_quantity_steps(2, 5, 0, 0), 'raised, no recipient');
	pg_assert_same(array(), pg_express_order_quantity_steps(2, 2, 9, 1), 'unchanged');
}

function test_express_order_quantity_charges_a_complete_recipient_again()
{
	pg_assert_same(array('shipping'), pg_express_order_quantity_steps(2, 5, 9, 1), 'raised, complete recipient');
	pg_assert_same(array('drop_units', 'shipping'), pg_express_order_quantity_steps(5, 2, 9, '1'), 'lowered, complete recipient');
	pg_assert_same(array(), pg_express_order_quantity_steps(2, 5, 9, 0), 'recipient without an address yet');
}

// express_order.php runs the steps after it writes a quantity.
function test_express_order_runs_the_quantity_steps()
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/express_order.php');
	$at = strpos($src, '"UPDATE order_items SET quantity = ? WHERE id = ?"');
	pg_assert_true($at !== false, 'quantity write found');
	pg_assert_true(strpos(substr($src, $at, 600), 'pg_express_order_quantity_written(') !== false, 'steps run after the write');
}
