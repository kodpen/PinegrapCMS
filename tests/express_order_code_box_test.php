<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the offer code box of the designed Express Order. It was drawn
 * empty although the order held a code, and the empty box, sent with the
 * purchase button, took the offer off.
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

// A box that comes back as it was drawn is no answer; one the shopper
// changed or emptied is.
function test_express_order_code_untouched()
{
	pg_assert_true(pg_express_order_code_untouched('YAZ', 'YAZ'), 'the code as drawn');
	pg_assert_true(pg_express_order_code_untouched(' yaz ', 'YAZ'), 'case and outer spaces make no other code');
	pg_assert_true(pg_express_order_code_untouched('', ''), 'drawn empty, sent empty: nobody emptied it');
	pg_assert_false(pg_express_order_code_untouched('', 'YAZ'), 'emptied by the shopper');
	pg_assert_false(pg_express_order_code_untouched('KIS', 'YAZ'), 'another code');
	pg_assert_false(pg_express_order_code_untouched('KIS', ''), 'a first code');
	pg_assert_false(pg_express_order_code_untouched(null, ''), 'no box on the page');
	pg_assert_false(pg_express_order_code_untouched('YAZ', null), 'a page that does not say what it drew');
	pg_assert_false(pg_express_order_code_untouched(array('YAZ'), 'YAZ'), 'a list is no code');
	pg_assert_false(pg_express_order_code_untouched('', array('')), 'a list says nothing');
}

// The billing prefill reads the code from the order, before the first submit
// only.
function test_express_order_fills_the_code()
{
	$source = pg_test_function_source('_eo_prefill_billing_fields');
	$gate = strpos($source, 'if ($lf->prefill()) {');
	$fill = strpos($source, "\$lf->assign_field_value('special_offer_code', (string)(\$order['special_offer_code'] ?? ''));");

	pg_assert_true(strpos($source, 'referral_source_code, special_offer_code') !== false, 'read from the order');
	pg_assert_true(($gate !== false) && ($fill !== false) && ($gate < $fill), 'filled before the first submit only');
}

// The page says which code it drew, and the untouched box is set aside before
// the purchase asks whether the code changed.
function test_express_order_asks_what_was_drawn_first()
{
	$widget = pg_test_function_source('_render_system_widget_express_order');
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/express_order.php');
	$untouched = strpos($source, "if (pg_express_order_code_untouched(\$_POST['special_offer_code'] ?? null, \$_POST['special_offer_code_drawn'] ?? null)) {");
	$changed = strpos($source, 'pg_express_order_code_changed(');

	pg_assert_true(strpos($widget, 'name="special_offer_code_drawn"') !== false, 'the widget writes it');
	pg_assert_true(strpos($widget, "_eo_tree_asks_opt_in(\$tree_decoded_for_eo, 'special_offer_code')") !== false, 'empty for a design without the box');
	pg_assert_true(($untouched !== false) && ($untouched < $changed), 'asked first');
}
