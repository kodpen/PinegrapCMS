<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a gift card code typed on the express order page or the order
 * preview and sent with the purchase button (pg_checkout_gift_card_typed(),
 * includes/fn/widgets_express_order.php): the order is not charged in full
 * without the card, the page comes back with it and the new total.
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

function test_checkout_gift_card_typed_holds_the_purchase()
{
	pg_assert_true(pg_checkout_gift_card_typed('ABCD1234', true), 'a code');
	pg_assert_true(pg_checkout_gift_card_typed(' 0 ', true), 'a zero is typed too');
	pg_assert_true(pg_checkout_gift_card_typed('--', true), 'dashes get the words of a code that was not found');
}

function test_checkout_gift_card_not_typed_lets_the_purchase_go()
{
	pg_assert_false(pg_checkout_gift_card_typed('', true), 'an empty box');
	pg_assert_false(pg_checkout_gift_card_typed('  ', true), 'only spaces');
	pg_assert_false(pg_checkout_gift_card_typed(null, true), 'no box on the page');
	pg_assert_false(pg_checkout_gift_card_typed(array('ABCD1234'), true), 'a list is no code');
	pg_assert_false(pg_checkout_gift_card_typed('ABCD1234', false), 'gift cards are switched off');
}

// Asked for a purchase only, never on the way back from a payment service,
// before the block that takes the card; the notice follows the card's row.
function test_express_order_gift_card_asked_before_the_update()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/express_order.php');

	$asked  = strpos($source, 'if ($order_submitted && !$is_gateway_return && pg_checkout_gift_card_typed(');
	$offer  = strpos($source, 'if ($order_submitted && !$is_gateway_return && pg_express_order_code_changed(');
	$update = strpos($source, '// if the order has not been submitted yet, then update order items');
	$insert = strpos($source, 'INSERT INTO applied_gift_cards');
	$notice = strpos($source, "lang('Your gift card has been applied. Please review the new total and submit the order again.')");

	pg_assert_true($asked !== false, 'the purchase asks whether a card was typed');
	pg_assert_true(($asked !== false) && ($asked < $offer), 'asked while the purchase still stands, so a code sent with it hides no card');
	pg_assert_true(($asked !== false) && ($asked < $update), 'asked before the update block');
	pg_assert_true(($notice !== false) && ($notice > $insert), 'the notice belongs to a card that was taken');
}

function test_order_preview_gift_card_goes_the_apply_way()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/order_preview.php');

	$asked  = strpos($source, '!$is_gateway_return && !isset($_POST[\'submit_apply_gift_card\'])');
	$insert = strpos($source, 'INSERT INTO applied_gift_cards');
	$notice = strpos($source, "lang('Your gift card has been applied. Please review the new total and submit the order again.')");
	$submit = strpos($source, "submit_order('order preview')");

	pg_assert_true(strpos($source, 'pg_checkout_gift_card_typed(') !== false, 'the purchase asks whether a card was typed');
	pg_assert_true(($asked !== false) && ($asked < $insert), 'never on the way back from a payment service');
	pg_assert_true(($notice !== false) && ($notice > $insert) && ($notice < $submit), 'the notice belongs to a card that was taken');
}
