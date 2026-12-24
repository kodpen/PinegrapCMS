<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the designed cart says about an offer code whose offer's
 * conditions the shopper does not meet. cart_action.php said the coupon was
 * applied for every code with a running offer, with no discount and the same
 * total. It asks includes/fn/cart_offer_code.php once the offers are worked
 * out, and says the classic cart's sentence when no offer of the code holds.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_offer_code.php');

function _pccn_offer($overrides = array())
{
	return array_merge(array('id' => 7, 'scope' => 'order', 'code' => 'MEMBERS', 'description' => 'Members save 10%'), $overrides);
}

// Whether the code of $offers applies when validate_offer() holds for the
// pairs of offer and recipient in $holds.
function _pccn_applies($offers, $holds, $used = array(), $ship_tos = array(), $recipients = false)
{
	return pg_cart_offer_code_applies($offers, $used, $ship_tos, $recipients, function ($offer_id, $ship_to_id) use ($holds) {
		return in_array(array((int) $offer_id, (int) $ship_to_id), $holds, true);
	});
}

function test_cart_code_conditions_met_applies()
{
	pg_assert_true(_pccn_applies(array(_pccn_offer()), array(array(7, 0))));
}

function test_cart_code_contact_group_not_met_does_not_apply()
{
	pg_assert_false(_pccn_applies(array(_pccn_offer()), array()));
}

function test_cart_code_minimum_subtotal_follows_the_cart()
{
	$subtotal = 5000;
	$valid = function () use (&$subtotal) {
		return $subtotal >= 10000;
	};

	pg_assert_false(pg_cart_offer_code_applies(array(_pccn_offer()), array(), array(), false, $valid), 'below the minimum');
	$subtotal = 15000;
	pg_assert_true(pg_cart_offer_code_applies(array(_pccn_offer()), array(), array(), false, $valid), 'after a quantity change');
}

// The discount took the subtotal under the offer's own minimum.
function test_cart_code_already_on_the_cart_applies()
{
	pg_assert_true(_pccn_applies(array(_pccn_offer(array('id' => '7'))), array(), array('7')));
}

function test_cart_code_another_offer_on_the_cart_does_not_count()
{
	pg_assert_false(_pccn_applies(array(_pccn_offer()), array(), array(3)));
}

function test_cart_code_one_recipient_is_enough()
{
	$offers = array(_pccn_offer(array('scope' => 'recipient')));

	pg_assert_true(_pccn_applies($offers, array(array(7, 12)), array(), array(11, 12), true), 'the second recipient');
	pg_assert_false(_pccn_applies($offers, array(array(7, 0)), array(), array(11, 12), true), 'no recipient');
	pg_assert_true(_pccn_applies($offers, array(array(7, 0)), array(), array(11, 12), false), 'a shop with one recipient');
	pg_assert_true(_pccn_applies(array(_pccn_offer()), array(array(7, 0)), array(), array(11), true), 'an offer of the whole order');
}

function test_cart_code_one_of_its_offers_is_enough()
{
	pg_assert_true(_pccn_applies(array(_pccn_offer(), _pccn_offer(array('id' => 8))), array(array(8, 0))));
}

function test_cart_code_not_met_text()
{
	$text = pg_cart_offer_code_not_met_text(array(
		_pccn_offer(array('description' => 'A < B')),
		_pccn_offer(array('description' => 'a < b')),
		_pccn_offer(array('description' => '')),
	));

	pg_assert_contains('(A &lt; B, MEMBERS)', $text, 'each message once, escaped; the code for an offer without one');
	pg_assert_true(strpos($text, '{var:') === false, 'every part is filled in');
}

// An unknown code and one out of its dates are refused before that, as they
// were; a code that is kept is answered once the offers are worked out.
function test_cart_action_answers_after_the_offers_are_worked_out()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/cart_action.php');

	$gate    = strpos($source, 'if ($offer_code && pg_special_offer_code_running($code)) {');
	$taken   = strpos($source, '$offer_code_taken = $code;');
	$refused = strpos($source, "'string' => 'The coupon \"{var:1}\" is invalid or expired.'");
	$offers  = strpos($source, "if (\$did_mutate) {\n    update_order_item_prices();\n    apply_offers_to_cart();");
	$asked   = strpos($source, 'pg_cart_offer_code_not_met($oid, $offer_code_taken)');
	$applied = strpos($source, "'string' => 'Coupon \"{var:1}\" applied.'");
	$leaves  = strpos($source, '&& !$lf->check_form_notices()');

	pg_assert_true(($gate !== false) && ($gate < $taken) && ($taken < $refused), 'only a running code is taken');
	pg_assert_true(($refused < $offers) && ($offers < $asked), 'asked after the offers');
	pg_assert_true(($asked < $applied) && ($applied < $leaves), 'said before the checkout is decided');
	pg_assert_same(1, substr_count($source, "'string' => 'Coupon \"{var:1}\" applied.'"), 'in one place');
}
