<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a contact group's minimum order (includes/fn/minimum_order.php):
 * the setting that maps a group to an amount, the highest of a customer's
 * groups, a guest, the limit itself and an order in another currency.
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
require_once(__DIR__ . '/helpers/checkout_source.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/minimum_order.php');

// J8: the setting is one JSON object of group id => whole minor units;
// anything else is dropped when read.
function test_minimum_order_setting_read_and_encode()
{
	pg_assert_same(array(), pg_minimum_order_read(''));
	pg_assert_same(array(), pg_minimum_order_read('not json'));
	pg_assert_same(array(), pg_minimum_order_read(null));
	pg_assert_same(array(4 => 150000, 9 => 20000), pg_minimum_order_read('{"4":150000,"9":"20000","0":500,"x":5,"7":0,"8":-3}'));
	pg_assert_same('{"4":150000}', pg_minimum_order_encode(array(4 => 150000, 7 => 0, 0 => 900)));
	pg_assert_same('', pg_minimum_order_encode(array()), 'an empty map removes the setting');
	pg_assert_same(array(4 => 150000, 9 => 30000), pg_minimum_order_put(array(4 => 150000, 9 => 20000), 9, 30000));
	pg_assert_same(array(4 => 150000), pg_minimum_order_put(array(4 => 150000, 9 => 20000), 9, 0), 'zero removes the group');
}

// J8: a deleted group's entry is ignored when read.
function test_minimum_order_deleted_group_ignored()
{
	pg_assert_same(array(4 => 150000), pg_minimum_order_existing(array(4 => 150000, 9 => 20000), array(4)));
	pg_assert_same(array(), pg_minimum_order_existing(array(9 => 20000), array()));
}

// J8: one group.
function test_minimum_order_one_group()
{
	pg_assert_same(150000, pg_minimum_order_for_groups(array(4 => 150000), array(4)));
	pg_assert_same(0, pg_minimum_order_for_groups(array(4 => 150000), array(5)), 'another group');
}

// J8: in several such groups the highest wins.
function test_minimum_order_two_groups_highest()
{
	pg_assert_same(150000, pg_minimum_order_for_groups(array(4 => 150000, 9 => 20000), array(9, 4, 12)));
	pg_assert_same(20000, pg_minimum_order_for_groups(array(4 => 150000, 9 => 20000), array('9')));
}

// J8: a guest matches none.
function test_minimum_order_guest_matches_none()
{
	pg_assert_same(0, pg_minimum_order_for_groups(array(4 => 150000), array()));

	$judged = pg_minimum_order_judge(0, 100);
	pg_assert_true($judged['ok']);
	pg_assert_same(0, $judged['missing']);
}

// J9: the limit itself passes; a minor unit less is refused with what is missing.
function test_minimum_order_the_limit_itself()
{
	pg_assert_same(array('ok' => true, 'minimum' => 150000, 'amount' => 150000, 'missing' => 0), pg_minimum_order_judge(150000, 150000));
	pg_assert_same(array('ok' => false, 'minimum' => 150000, 'amount' => 149999, 'missing' => 1), pg_minimum_order_judge(150000, 149999));
	pg_assert_same(array('ok' => true, 'minimum' => 150000, 'amount' => 200000, 'missing' => 0), pg_minimum_order_judge(150000, 200000));
}

// J9: an order in another currency is turned into the base currency with
// round(), never cut with (int), and then compared.
function test_minimum_order_other_currency()
{
	// 3 units per base unit: 449999 / 3 = 149999.67, rounded up to 150000.
	pg_assert_same(150000, pg_minimum_order_base_amount(449999, 3.0));
	pg_assert_true(pg_minimum_order_judge(150000, pg_minimum_order_base_amount(449999, 3.0))['ok'], 'rounded, not cut');
	pg_assert_same(149999, pg_minimum_order_base_amount(449997, 3.0));
	pg_assert_false(pg_minimum_order_judge(150000, pg_minimum_order_base_amount(449997, 3.0))['ok']);
	pg_assert_same(1234, pg_minimum_order_base_amount(1234, 1.0), 'the base currency');
	pg_assert_same(1234, pg_minimum_order_base_amount(1234, 0), 'a rate of zero counts as the base');
	pg_assert_same(1235, pg_minimum_order_base_amount(1234.6, 1.0));
}

// J10: a group without a minimum works as today; no switch.
function test_minimum_order_no_minimum_as_today()
{
	pg_assert_same(0, pg_minimum_order_for_groups(array(), array(4, 9)));
	pg_assert_true(pg_minimum_order_judge(0, 0)['ok'], 'an empty cart of a customer without a minimum');
}

// The money box: an amount typed in major units becomes whole minor units;
// empty is none; a negative one is refused.
function test_minimum_order_posted_amount()
{
	pg_assert_same(150000, pg_minimum_order_posted('1.500,00'));
	pg_assert_same(150000, pg_minimum_order_posted('1500'));
	pg_assert_same(1999, pg_minimum_order_posted('19.99'));
	pg_assert_same(0, pg_minimum_order_posted(''));
	pg_assert_same(null, pg_minimum_order_posted('-5'));
}

// The wiring: the one refusal before the pre-save hook, the cart's warning
// before its messages are drawn, the edit screen's card and save.
function test_minimum_order_wiring()
{
	$submit = pg_test_checkout_source('submit_order.php');
	$cart = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_cart.php');
	$edit = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_contact_group.php');

	pg_assert_same(1, substr_count($submit, 'pg_minimum_order_check('), 'one refusal');
	pg_assert_true(strpos($submit, 'pg_minimum_order_check(') < strpos($submit, 'eval(prepare_for_eval($pre_save_hook_code));'), 'before the pre-save hook');
	pg_assert_contains("\$liveform->mark_error('minimum_order', \$minimum_order['message']);", $submit);

	pg_assert_contains('pg_minimum_order_check(pg_minimum_order_customer(), (int) round((float) get_order_subtotal()), 1.0, \'cart\')', $cart, 'the cart asks the same function');
	pg_assert_true(strpos($cart, 'pg_minimum_order_check(') < strpos($cart, "_pg_inject_messages_node(\$tree_decoded, 'shopping_cart');"), 'before the messages are drawn');

	$classic = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_shopping_cart.php');
	pg_assert_contains('pg_minimum_order_check(pg_minimum_order_customer(), (int) round((float) get_order_subtotal()), 1.0, \'cart\')', $classic, 'the classic cart asks the same function');
	pg_assert_contains("\$form->add_warning(\$minimum_order['message']);", $classic);
	pg_assert_true(strpos($classic, 'pg_minimum_order_check(') > strpos($classic, '$result = apply_offers_to_cart();'), 'the classic cart checks the refreshed line prices');
	pg_assert_true(strpos($classic, 'pg_minimum_order_check(') > strpos($classic, 'update_order_item_prices();'), 'after the price refresh');
	pg_assert_true(strpos($classic, 'pg_minimum_order_check(') < strpos($classic, '$form->get_warnings() .'), 'before the messages are drawn');
	pg_assert_contains("\$form->output_errors() .\n            \$form->get_warnings() .", $classic, 'the system layout shows the warning');

	pg_assert_contains('pg_minimum_order_card($liveform)', $edit, 'the field on the edit screen');
	pg_assert_contains('pg_minimum_order_save($id, $minimum_order_posted)', $edit, 'kept in the one setting');
}

// Emptying the map removes the row only while it still holds what was read,
// as a set does: a group saved meanwhile by another person keeps its amount.
function test_minimum_order_empty_map_removed_only_as_read()
{
	pg_assert_same(
		array("DELETE FROM config_text WHERE (name = ?) AND (value = ?)", array('contact_group_minimum_order', '{"4":150000}')),
		pg_minimum_order_clear_query('{"4":150000}')
	);

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/minimum_order.php');
	pg_assert_false(strpos($source, "pg_config_text_save(PG_MINIMUM_ORDER_SETTING, '')") !== false, 'no plain delete of the row');
}

// An amount the setting cannot hold is refused, not saved as no minimum: a
// positive one below a minor unit, and one above the largest minimum.
function test_minimum_order_posted_out_of_range()
{
	pg_assert_same(null, pg_minimum_order_posted('0.004'), 'below a minor unit');
	pg_assert_same(1, pg_minimum_order_posted('0.005'));
	pg_assert_same(null, pg_minimum_order_posted('99999999999999999999'), 'too large');
	pg_assert_same(PG_MINIMUM_ORDER_MAX, pg_minimum_order_posted((string) (PG_MINIMUM_ORDER_MAX / 100)));
	pg_assert_same(0, pg_minimum_order_posted('0'), 'zero is none');
}

// The missing amount shown in the visitor's currency is rounded up to a whole
// minor unit, never down to 0.00 or below what still has to be added.
function test_minimum_order_shown_missing_rounded_up()
{
	pg_assert_same(1, pg_minimum_order_shown_missing(1, 0.03), 'a refused order never shows 0.00 missing');
	pg_assert_same(301, pg_minimum_order_shown_missing(10015, 0.03), 'adding the amount shown reaches the minimum');
	pg_assert_same(500, pg_minimum_order_shown_missing(500, 1.0), 'the base currency as it is');
	pg_assert_same(3000, pg_minimum_order_shown_missing(1000, 3.0));
	pg_assert_same(0, pg_minimum_order_shown_missing(0, 0.03), 'nothing missing');
	pg_assert_same(500, pg_minimum_order_shown_missing(500, 0), 'a rate of zero counts as the base');
}

// A market cart's lines are priced in its own currency: the minimum (base)
// is converted at the cart's rate, as an offer's threshold is, and compared
// with the goods as charged; never the cart's figures taken as base.
function test_minimum_order_market_cart_own_currency()
{
	// EUR cart, 0.03 EUR for one base unit: a 3,000.00 base minimum is 90.00 EUR.
	$eur = pg_market_cart_state_for(2, 'EUR', '0.03', '', 'TRY');
	$judged = pg_minimum_order_judge_in_cart(300000, 9500, $eur);
	pg_assert_true($judged['ok'], '95.00 EUR of goods reach a 3,000.00 base minimum');
	pg_assert_same(300000, $judged['minimum'], 'the minimum stays in base for the log');
	pg_assert_same(9000, $judged['cart_minimum']);

	$judged = pg_minimum_order_judge_in_cart(300000, 8950, $eur);
	pg_assert_false($judged['ok']);
	pg_assert_same(50, $judged['missing'], 'the missing amount in the cart currency');

	// A currency without decimals: the converted minimum is whole units.
	$jpy = pg_market_cart_state_for(3, 'JPY', '4.567', '', 'TRY');
	$judged = pg_minimum_order_judge_in_cart(100000, 456000, $jpy);
	pg_assert_same(456700, $judged['cart_minimum']);
	pg_assert_same(700, $judged['missing']);

	// A market in the base currency and no market at all: as before.
	pg_assert_same(pg_minimum_order_judge(150000, 149999) + array('cart_minimum' => 150000), pg_minimum_order_judge_in_cart(150000, 149999, pg_market_cart_state_for(1, 'TRY', '1', '', 'TRY')));
	pg_assert_same(pg_minimum_order_judge(150000, 150000) + array('cart_minimum' => 150000), pg_minimum_order_judge_in_cart(150000, 150000, null));

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/minimum_order.php');
	pg_assert_contains('pg_minimum_order_judge_in_cart($minimum, $amount, $state)', $source, 'the check judges a market cart in its own currency');
}

// A deleted group takes its minimum with it, on the edit screen and through
// the API: a server that hands the freed id to the next group (InnoDB before
// MySQL 8 sets AUTO_INCREMENT from the highest id at start) must not give
// that new group the old group's minimum.
function test_minimum_order_removed_with_the_group()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_contact_group.php');
	$delete = strpos($source, 'DELETE FROM contact_groups WHERE id');
	$removed = strpos($source, 'pg_minimum_order_save($id, 0)');
	pg_assert_true(($delete !== false) && ($removed !== false) && ($removed > $delete), 'edit_contact_group.php removes the minimum when it deletes the group');

	// The API and the Workspace delete through pg_contact_group_delete().
	$api = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/contact_groups.php');
	pg_assert_contains('pg_contact_group_delete($id)', $api, 'the API deletes through the shared helper');
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/contacts.php');
	preg_match('/^function pg_contact_group_delete\\(.*?^\\}/ms', $source, $match);
	pg_assert_contains("'contact_groups'                      => 'id'", $match[0] ?? '', 'the helper deletes the group');
	pg_assert_contains('pg_minimum_order_save($id, 0)', $match[0] ?? '', 'the helper removes the minimum');
}

// A page form that keeps its warnings until a messages box shows them.
class pg_test_minimum_order_form
{
	public $warnings = array();

	function get_warning_messages()
	{
		return $this->warnings;
	}

	function add_warning($warning)
	{
		$this->warnings[] = $this->defuse_message($warning);
	}

	function defuse_message($message)
	{
		return str_replace('^^', '&#94;&#94;', $message);
	}
}

// The cart's warning is added once: a render whose messages are held back
// (the designer's Preview) left it pending, and the next visit to the cart
// showed it twice.
function test_minimum_order_warning_added_once()
{
	$form = new pg_test_minimum_order_form();
	pg_minimum_order_add_warning_once($form, 'Orders from your account start at ^^x^^.');
	pg_minimum_order_add_warning_once($form, 'Orders from your account start at ^^x^^.');
	pg_assert_same(array('Orders from your account start at &#94;&#94;x&#94;&#94;.'), $form->warnings, 'once, as stored');

	pg_minimum_order_add_warning_once($form, 'Another warning.');
	pg_assert_same(2, count($form->warnings), 'another warning is still added');

	pg_minimum_order_add_warning_once(null, 'No form.');
	pg_minimum_order_add_warning_once($form, '');
	pg_assert_same(2, count($form->warnings), 'nothing for no form or no message');

	$cart = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_cart.php');
	pg_assert_contains("pg_minimum_order_add_warning_once(\$_pg_cart_form_lf, \$_pg_cart_minimum['message']);", $cart, 'the cart widget adds it once');
}

// The express order page is the cart and the checkout in one: a customer
// below their group's minimum is told there before filling the form, not
// only by the refusal after it, in the designer widget and the classic page.
function test_minimum_order_express_order_warns()
{
	$widget = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_cart.php');
	$at = strpos($widget, '$_eo_lf = class_exists(\'liveform\')');
	$warn = strpos($widget, 'pg_minimum_order_warn($_eo_lf)', (int) $at);
	pg_assert_true(($at !== false) && ($warn !== false), 'the express order widget warns');
	pg_assert_true($warn > strpos($widget, '$_eo_offers = ($_eo_write && function_exists(\'apply_offers_to_cart\'))'), 'after the offers refresh the line prices');
	pg_assert_true($warn > strpos($widget, 'if ($cart_count === 0) {', (int) $at), 'only with lines in the cart');
	pg_assert_true($warn < strpos($widget, '$errors_html  = $_eo_lf ? (string)$_eo_lf->output_errors()'), 'before the messages are drawn');
	pg_assert_contains("\$sections_html['errors_notices'] = \$eo_has_messages_node ? '' : (\$errors_html . \$warnings_html . \$notices_html);", $widget, 'the errors section shows warnings');
	pg_assert_contains(". \$errors_html\n        . \$warnings_html\n        . \$notices_html", $widget, 'the plain layout shows warnings');
	pg_assert_contains("if (method_exists(\$_eo_lf, 'clear_warnings')) \$_eo_lf->clear_warnings();", $widget, 'shown warnings are taken from the session');

	$classic = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_express_order.php');
	$warn = strpos($classic, 'pg_minimum_order_warn($form)');
	pg_assert_true($warn !== false, 'the classic express order page warns');
	pg_assert_true($warn > strpos($classic, '$result = apply_offers_to_cart();'), 'after the offers');
	pg_assert_contains("\$form->output_errors() . '\n            ' . \$form->get_warnings() . '\n            ' . \$form->output_notices()", $classic, 'the system layout shows the warning');

	$liveform = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/liveform.class.php');
	pg_assert_contains('function clear_warnings()', $liveform);
}
