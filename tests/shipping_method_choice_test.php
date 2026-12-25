<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the shipping method a checkout page ticks
 * (includes/fn/shipping_method_choice.php): one the buyer chose is never
 * replaced, and a pickup is never chosen for them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipping_method_choice.php');

function _shipping_method_choice($chosen, $default, $state)
{
	return array('chosen' => $chosen, 'default' => $default, 'state' => $state);
}

function test_shipping_method_choice_of_the_buyer_is_never_replaced()
{
	pg_assert_same(_shipping_method_choice('7', '', ''), pg_shipping_method_choice(array(5, 7), array(), '7'), 'still offered');
	pg_assert_same(_shipping_method_choice('5', '', ''), pg_shipping_method_choice(array(5, 7), array(5), 5), 'a pickup they chose');
	pg_assert_same(_shipping_method_choice('', '', 'gone'), pg_shipping_method_choice(array(5, 7), array(), '9'), 'gone, several left');
	pg_assert_same(_shipping_method_choice('5', '', 'left'), pg_shipping_method_choice(array(5), array(), '9'), 'gone, one left that sends');
	pg_assert_same(_shipping_method_choice('', '', 'gone'), pg_shipping_method_choice(array(5), array(5), '9'), 'gone, one pickup left');
	pg_assert_same(_shipping_method_choice('', '', 'gone'), pg_shipping_method_choice(array(5, 7), array(5), '9'), 'one sending method beside a pickup is no single one');
	pg_assert_same(_shipping_method_choice('', '', 'gone'), pg_shipping_method_choice(array(), array(), '9'), 'nothing left');
}

function test_shipping_method_choice_before_the_buyer_has_one()
{
	foreach (array('', '0', 0, null, 'x', array('7')) as $none) {
		pg_assert_same(_shipping_method_choice('', '5', ''), pg_shipping_method_choice(array(5, 7), array(), $none), 'the cheapest is the default');
	}

	pg_assert_same(_shipping_method_choice('', '7', ''), pg_shipping_method_choice(array(5, 7), array(5), ''), 'a cheaper pickup is passed over');
	pg_assert_same(_shipping_method_choice('', '', ''), pg_shipping_method_choice(array(5, 7), array(5, 7), ''), 'every method is a pickup');
	pg_assert_same(_shipping_method_choice('5', '5', ''), pg_shipping_method_choice(array(5), array(), ''), 'a single one that sends');
	pg_assert_same(_shipping_method_choice('', '', ''), pg_shipping_method_choice(array(5), array(5), ''), 'a single pickup');
}

function test_shipping_method_choice_sentences()
{
	$ask = ' ' . lang('Please choose another one.');
	pg_assert_same(lang('The shipping method you chose is not offered for this arrival date.') . $ask, pg_shipping_method_gone_text('arrival_date'));
	pg_assert_same(lang('The shipping method you chose is not offered for this address.') . $ask, pg_shipping_method_gone_text('address'));
	pg_assert_same(lang('The shipping method you chose is not offered any more.') . ' ' . lang('The only one left has been selected.'), pg_shipping_method_gone_text('', true));
}

// The submit refuses with the page's own sentence, and a refused method's cost
// leaves the recipient: the order's totals add up every recipient's.
function test_shipping_method_choice_is_the_submits_answer_too()
{
	$shipping = (string) file_get_contents(PG_FUNCTIONS_DIR . '/shipping.php');
	$check = substr($shipping, (int) strpos($shipping, 'function check_shipping_method('));
	pg_assert_same(2, substr_count($check, "pg_shipping_method_gone_text('arrival_date')"), 'the cut-off and the delivery date');
	pg_assert_contains('pg_shipping_method_gone_text($code)', $check, 'the address');
	pg_assert_contains("'choice' => \$choice", $shipping, 'the list says which one is ticked');

	$submit = (string) file_get_contents(PG_FUNCTIONS_DIR . '/express_order.php');
	pg_assert_contains('$complete ? \'\' : ", shipping_cost = 0, original_shipping_cost = 0, offer_id = 0"', $submit);
}
