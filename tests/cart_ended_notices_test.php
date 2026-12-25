<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a shopper reads when an offer or a gift card on the cart ended since
 * the cart was last looked at (includes/fn/cart_ended_notices.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/cart_ended_notices.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_ended_notices.php');
}

function test_cart_ended_offer_ids()
{
	$offer = array('id' => 4, 'status' => 'enabled', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'require_code' => '0', 'code' => 'YEAR');

	pg_assert_same(array(), pg_cart_ended_offer_ids(array($offer), '2026-12-31', ''), 'the last day counts whole');
	pg_assert_same(array(4), pg_cart_ended_offer_ids(array($offer), '2027-01-01', ''), 'the day after');
	pg_assert_same(array(4), pg_cart_ended_offer_ids(array(array('status' => 'disabled') + $offer), '2026-12-31', ''), 'switched off');
	pg_assert_same(array(4), pg_cart_ended_offer_ids(array(array('id' => 4, 'status' => null, 'start_date' => null, 'end_date' => null, 'require_code' => 0, 'code' => '')), '2026-12-31', ''), 'deleted');
}

// A key code past its last day ends the offer it opened; an offer that needs
// no code, or another code's offer, goes on.
function test_cart_ended_offer_ids_key_code()
{
	$offer = array('id' => 7, 'status' => 'enabled', 'start_date' => '2026-12-01', 'end_date' => '2027-12-31', 'require_code' => '1', 'code' => 'VIP');

	pg_assert_same(array(7), pg_cart_ended_offer_ids(array($offer), '2027-01-01', 'vip'), 'its key code ended');
	pg_assert_same(array(), pg_cart_ended_offer_ids(array($offer), '2027-01-01', ''), 'no key code ended');
	pg_assert_same(array(), pg_cart_ended_offer_ids(array($offer), '2027-01-01', 'other'), 'the key code of another offer');
	pg_assert_same(array(), pg_cart_ended_offer_ids(array(array('require_code' => '0') + $offer), '2027-01-01', 'vip'), 'needs no code');
}

function test_cart_ended_gift_card()
{
	pg_assert_same(false, pg_cart_gift_card_ended('0000-00-00', '2027-01-01'), 'never ends');
	pg_assert_same(false, pg_cart_gift_card_ended('', '2027-01-01'), 'no date');
	pg_assert_same(false, pg_cart_gift_card_ended('2026-12-31', '2026-12-31'), 'the last day counts whole');
	pg_assert_same(true, pg_cart_gift_card_ended('2026-12-31', '2027-01-01'), 'the day after');
}

// Taken off in a request that shows nothing, an offer is told on the next
// cart or checkout page, once, and only for its own order.
function test_cart_ended_notices_kept_and_told_once()
{
	$before = $_SESSION ?? null;
	$_SESSION = array();

	pg_cart_ended_keep(12, 'offer', 'Year <end> sale');
	pg_cart_ended_keep(12, 'offer', 'Year <end> sale');
	pg_cart_ended_keep(12, 'gift_card', '****4444');
	$notices = pg_cart_ended_notices(12);

	pg_assert_same(2, count($notices), 'one sentence each');
	pg_assert_contains('Year &lt;end&gt; sale', $notices[0], 'the offer, escaped');
	pg_assert_contains('4444', $notices[1], 'the card');
	pg_assert_same(array(), pg_cart_ended_notices(12), 'told once');

	pg_cart_ended_keep(12, 'offer', 'Old cart');
	pg_assert_same(array(), pg_cart_ended_notices(13), 'another order');
	pg_assert_same(array(), pg_cart_ended_notices(12), 'forgotten with it');

	$_SESSION = $before ?? array();
}

// The cart and every checkout page ask first; the submit asks for itself and
// a payment on its way is never stopped.
function test_cart_ended_when_looked_for()
{
	pg_assert_same(true, pg_cart_ended_looks(array(), 'GET', false), 'a page');
	pg_assert_same(false, pg_cart_ended_looks(array(), 'POST', false), 'the submit has its own check');
	pg_assert_same(false, pg_cart_ended_looks(array(), 'GET', true), 'a payment returns');
	pg_assert_same(false, pg_cart_ended_looks(array('payment_state' => array('x' => 1)), 'GET', false), 'a payment waits');
}

function test_cart_ended_callers()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/cart_product_changes.php'));
	$notices = substr($source, strpos($source, 'function pg_cart_gone_line_notices('), 1200);
	$pricing = substr($source, strpos($source, 'function pg_cart_take_unshipped_lines('), 300);

	$gone = substr($source, strpos($source, 'function pg_cart_take_gone_lines('), 400);

	pg_assert_contains('pg_cart_ended_look(', $gone, 'every cart and checkout page looks');
	pg_assert_contains('pg_cart_ended_notices(', $notices, 'and tells');
	pg_assert_contains('pg_cart_ended_offers_keep(', $pricing, 'a request that prices the cart and shows nothing');
}

// A price corrected while an offer lowers the line: the line's own price is
// the offer's work, so the list price beside it is what is compared.
function test_cart_list_price_moves_under_an_offer()
{
	$line = array('id' => 5, 'list_price' => 9000, 'discounted_by_offer' => '1', 'added_by_offer' => '0');

	pg_assert_same(array(5 => array('from' => 900, 'to' => 9000)), pg_cart_list_price_moves(array(5 => 900), array($line)), 'corrected at noon');
	pg_assert_same(array(), pg_cart_list_price_moves(array(5 => 9000), array($line)), 'the same price');
	pg_assert_same(array(), pg_cart_list_price_moves(array(), array($line)), 'not seen before');
	pg_assert_same(array(), pg_cart_list_price_moves(array(5 => 900), array(array('discounted_by_offer' => '0') + $line)), 'the pricing of the line tells it');
	pg_assert_same(array(), pg_cart_list_price_moves(array(5 => 900), array(array('added_by_offer' => '1') + $line)), 'a gift has no price to tell');
}
