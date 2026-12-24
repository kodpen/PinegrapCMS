<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the phone a checkout writes onto a contact card that is not
 * updated from the billing block (pg_checkout_contact_phone_fill(),
 * includes/fn/contacts.php), and for the mark that says whether the layout
 * drew the "Update my contact info" box.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_unasked.php');

function test_checkout_contact_phone_fills_an_empty_card()
{
	pg_assert_same(array('business_phone' => '+49 30 901820'), pg_checkout_contact_phone_fill(array('business_phone' => ''), ' +49 30 901820 ', 'false'), 'kept as typed, trimmed');
	pg_assert_same(array('business_phone' => '020 7946 0018'), pg_checkout_contact_phone_fill(array('business_phone' => null), '020 7946 0018', 'false'), 'a card that never had one');
	pg_assert_same(array('business_phone' => '5'), pg_checkout_contact_phone_fill(array('business_phone' => '  '), '5', 'false'), 'spaces are no phone');
	pg_assert_same(50, mb_strlen(pg_checkout_contact_phone_fill(array('business_phone' => ''), str_repeat('7', 80), 'false')['business_phone']), 'cut to the column');
}

function test_checkout_contact_phone_leaves_a_card_with_one()
{
	pg_assert_same(array(), pg_checkout_contact_phone_fill(array('business_phone' => '212 555 0100'), '212 555 0199', 'false'), 'the card names a phone');
	pg_assert_same(array(), pg_checkout_contact_phone_fill(array('business_phone' => ''), '  ', 'false'), 'nothing typed');
	pg_assert_same(array(), pg_checkout_contact_phone_fill(array(), '', 'false'));
}

// The box is the buyer's answer; a form that does not say is not guessed at.
function test_checkout_contact_phone_keeps_to_the_box()
{
	$card = array('business_phone' => '');

	pg_assert_same(array(), pg_checkout_contact_phone_fill($card, '212 555 0199', 'true'), 'drawn and left unticked');
	pg_assert_same(array(), pg_checkout_contact_phone_fill($card, '212 555 0199', ''), 'a form without the mark');
	pg_assert_same(array(), pg_checkout_contact_phone_fill($card, '212 555 0199', array('false')), 'not a single value');
}

function test_checkout_update_contact_marker_follows_the_layout()
{
	$mark = function ($value) {
		return '<input type="hidden" name="update_contact_displayed" value="' . $value . '">';
	};
	$box = '<input type="checkbox" name="update_contact" value="1" checked="checked">';

	pg_assert_same($box . $mark('true'), pg_checkout_update_contact_marker($box . $mark('true')), 'drawn');
	pg_assert_same($mark('false'), pg_checkout_update_contact_marker($mark('true')), 'not drawn');
	pg_assert_same($box . $mark('true'), pg_checkout_update_contact_marker($box . $mark('false')), 'the last post\'s mark is not kept');
	pg_assert_same('<!-- ' . $box . ' -->' . $mark('false'), pg_checkout_update_contact_marker('<!-- ' . $box . ' -->' . $mark('true')), 'commented out');
	pg_assert_same('<form></form>', pg_checkout_update_contact_marker('<form></form>'), 'a layout without the system fields');
}

function test_checkout_forms_and_handlers_carry_the_mark()
{
	foreach (array('get_billing_information.php' => '$output', 'get_express_order.php' => '$content') as $file => $name) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains('<input type="hidden" name="update_contact_displayed" value="true">', $source, $file);
		pg_assert_true(strpos($source, $name . ' = pg_checkout_update_contact_marker(' . $name . ');') > strpos($source, '$form->prepare(' . $name . ')'), $file . ': after the form filled its values in');
	}

	foreach (array('widgets_cart.php', 'widgets_billing_information.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/' . $file);
		pg_assert_contains('update_contact_displayed', $source, $file);
		pg_assert_contains(", 'update_contact') ? 'true' : 'false'", $source, $file);
	}

	foreach (array('express_order.php', 'billing_information.php', 'submit_order.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains("pg_checkout_fill_contact_phone((int) \$contact_id, (string) \$liveform->get_field_value('billing_phone_number'), \$liveform->get_field_value('update_contact_displayed'), (int) \$user_id", $source, $file);
	}
}
