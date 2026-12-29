<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the total of the express order page and the order preview, which
 * add up in decimals (pg_amount_whole(), includes/fn/order_currency.php): an
 * order its store credit or gift card pays whole asks for no way to pay, one
 * hundredth due still does, and no amount changes.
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

// The page's total: subtotal, discount, tax and shipping, then the cards.
function checkout_total_whole_test_total($subtotal, $discount, $tax, $shipping, $cards)
{
	$total = $subtotal / 100;
	$total -= $discount / 100;
	$total += $tax / 100;
	$total += $shipping / 100;
	$total = pg_amount_whole($total);

	return pg_amount_whole($total - $cards / 100);
}

function test_checkout_total_whole_the_reported_order()
{
	pg_assert_true((7.99 + 0.80 - 8.79) > 0, 'the plain sum leaves a remainder');
	pg_assert_same(0.0, checkout_total_whole_test_total(799, 0, 80, 0, 879), 'nothing is due');
	pg_assert_same('0', (string) checkout_total_whole_test_total(799, 0, 80, 0, 879), 'the hidden field holds 0');
	pg_assert_same('0', (string) pg_amount_whole(-1.0E-15), 'no minus before a zero');
	pg_assert_same(0.01, checkout_total_whole_test_total(799, 0, 80, 0, 878), 'one hundredth is due');
}

// Against the whole numbers submit_order.php charges.
function test_checkout_total_whole_over_amounts_and_rates()
{
	$wrong = array();
	$remainders = 0;

	foreach (array('0', '1', '7', '8.25', '10', '18', '19', '20') as $rate) {
		for ($subtotal = 1; $subtotal <= 20000; $subtotal += 7) {
			$tax = (int) pg_tax_apply_rate($subtotal, $rate);

			foreach (array(array(0, 0), array(0, 599), array(intdiv($subtotal, 3), 0), array(intdiv($subtotal, 3), 1295)) as $more) {
				$due = $subtotal - $more[0] + $tax + $more[1];
				$plain = $subtotal / 100 - $more[0] / 100 + $tax / 100 + $more[1] / 100;
				$remainders += (($plain - $due / 100) > 0) ? 1 : 0;

				foreach (array(0, 1, $due - 1, $due) as $cards) {
					$total = checkout_total_whole_test_total($subtotal, $more[0], $tax, $more[1], $cards);
					$left = $due - $cards;

					if (($total !== $left / 100 + 0.0) || (($total > 0) !== ($left > 0)) || (round($total * 100) !== round(($plain - $cards / 100) * 100) + 0.0)) {
						$wrong[] = $rate . '% ' . $subtotal . ' ' . implode('/', $more) . ' cards ' . $cards;
					}
				}
			}
		}
	}

	pg_assert_true($remainders > 0, 'the amounts tried include ones that leave a remainder');
	pg_assert_same(array(), array_slice($wrong, 0, 5), 'every total is the whole-number one, above zero only when something is due');
}

// Both layouts of both pages, before the cards are asked and once they are taken off.
function test_checkout_total_whole_on_both_pages()
{
	foreach (array('get_express_order.php', 'get_order_preview.php') as $file) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		foreach (array('$grand_total', '$total') as $name) {
			$before = strpos($source, ' ' . $name . ' = pg_amount_whole(' . $name . ');');
			$asked = strpos($source, 'if ((' . $name . ' > 0)');
			$after = strpos($source, ' ' . $name . ' = pg_amount_whole(' . $name . ' - $gift_card_discount);');
			$due = strpos($source, 'if (' . $name . ' > 0) {');

			pg_assert_true(($before !== false) && ($before < $asked) && ($asked < $after) && ($after < $due), $file . ' ' . $name . ': whole before each question');
			pg_assert_same(1, substr_count($source, $name . ' - $gift_card_discount'), $file . ' ' . $name . ': the cards are taken off once');
			pg_assert_same(0, substr_count($source, $name . ' -= $gift_card_discount'), $file . ' ' . $name . ': never without it');
		}
	}
}
