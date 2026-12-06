<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the order view's cancel and return forms
 * (includes/fn/widgets_parts_forms.php): who is offered the cancel form,
 * the page each form comes back to, a label's control.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// cancel_order.php lets only the signed-in owner cancel: a guest who has
// just ordered and the receipt e-mail are offered no form.
function test_order_view_forms_hunt_cancel_only_for_the_owner()
{
	pg_assert_true(pg_sw_order_view_can_cancel(true, 'complete', true, false), 'the owner on the site');
	pg_assert_false(pg_sw_order_view_can_cancel(true, 'complete', false, false), 'a guest who has just ordered');
	pg_assert_false(pg_sw_order_view_can_cancel(true, 'complete', true, true), 'the receipt e-mail');
	pg_assert_false(pg_sw_order_view_can_cancel(false, 'complete', true, false), 'the setting off');
	pg_assert_false(pg_sw_order_view_can_cancel(true, 'cancelled', true, false), 'already cancelled');
	pg_assert_false(pg_sw_order_view_can_cancel(true, 'incomplete', true, false), 'a basket');
	pg_assert_true(pg_sw_order_view_can_cancel(true, 'exported', true, false), 'exported');
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	pg_assert_contains("pg_sw_order_view_can_cancel(\$_ov_cancel_allowed, \$order['status'], \$is_owner, !empty(\$sw_ctx['email']))", $src, 'the order view asks it');
}
