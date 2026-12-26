<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the Order View widget tells of an order that waits for its payment
 * (includes/fn/widgets_order_told.php): every product that opens later is
 * named, not the first of them alone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_order_told.php');

// A club term and a gift card paid by bank transfer: the page named the club
// alone, so the buyer read that the card had been sent.
function test_craft_brewery_every_waiting_product_is_told()
{
	$text = pg_order_view_told_waiting(array(
		85 => '<p>Beer Club &amp; box: Opens when your payment arrives</p>',
		81 => '',
		82 => '<p>Gift Card: Sent when your payment arrives</p>',
		86 => '<p>Gift Card: Sent when your payment arrives</p>',
	));
	pg_assert_same("Beer Club & box: Opens when your payment arrives\nGift Card: Sent when your payment arrives", $text, 'each once, as plain text');
	pg_assert_same('', pg_order_view_told_waiting(array()), 'nothing waits');

	$told = array('account_email' => '', 'account_url' => '', 'account_mine' => false, 'waiting' => $text, 'no_renewal' => '', 'members' => array(), 'contents' => array(), 'bookings' => array(), 'events' => array(), 'return_url' => '');
	$drawn = "Beer Club &amp; box: Opens when your payment arrives<br>Gift Card: Sent when your payment arrives";
	pg_assert_contains($drawn, pg_order_view_told_html($told, '{}'), 'a line each above the order, escaped');
	pg_assert_same($drawn, pg_order_view_told_values($told)['__access_waiting_text'], 'and in the token');
}
