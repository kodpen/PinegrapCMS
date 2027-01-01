<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A gift card's Delivery Date in the designed cart (cart_action.php): one in
 * the past or one that is no date was stored blank without a word, which
 * means "send now", so the card went out at once. It is refused as the
 * express order refuses it, and the rest of the post is saved.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_cart_gift_card_delivery_date_in_the_past_is_refused()
{
	$out = trim((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/cart_gift_cards_run.php')));
	$said = array();

	foreach (explode("\n", $out) as $line) {
		$parts = explode(' = ', $line, 2);
		$said[$parts[0]] = $parts[1] ?? '';
	}

	// The card's other fields and the line's second card are saved each time.
	$saved = function ($date) { return '1 new@example.com New Hi [' . $date . '] | 2 two@example.com Old Old [TOMORROW]'; };
	$past = ' | 1_gift_card_delivery_date: Delivery Date may not contain a date in the past. <YESTERDAY>';
	$unread = ' | 1_gift_card_delivery_date: Delivery Date must contain a valid date. ';

	pg_assert_same(array(
		'yesterday' => $saved('STORED') . $past,
		'yesterday, day first' => $saved('STORED') . $past,
		'today' => $saved(''),
		'tomorrow' => $saved('TOMORROW'),
		'no date' => $saved('STORED') . $unread . '<2027-02-31>',
		'words' => $saved('STORED') . $unread . '<next week>',
		'blank' => $saved(''),
		'empty column' => $saved(''),
		'not on the form' => $saved('STORED'),
	), $said, 'a refused date keeps the stored one, with the sentence and what was typed');
}

// Checkout asks the form for errors after the gift cards are saved, so a
// refused date holds the visitor on the cart.
function test_cart_gift_card_refused_date_holds_the_checkout()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/cart_action.php');
	$mark = strpos($source, '$lf->mark_error($_pg_gc_name, $_pg_gc_refusal);');
	$hold = strpos($source, 'if ($checkout && $oid > 0 && !$lf->check_form_errors() && !$lf->check_form_notices()) {');

	pg_assert_true(($mark !== false) && ($hold !== false) && ($mark < $hold), 'the refusal stands before the checkout page is chosen');
	pg_assert_true(strpos(substr($source, (int) $mark, $hold - $mark), 'unmark_error') === false, 'nothing takes it back');
}
