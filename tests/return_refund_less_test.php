<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The return invoice screen warns when the refund was smaller than the goods.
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

function test_return_refund_less_names_the_three_amounts()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_refund_less.php');
	$money = function ($cents) {
		return '<' . $cents . '>';
	};
	$text = pg_return_refund_less_text(21650, 43300, $money);

	pg_assert_contains('<21650>', $text, 'what was refunded');
	pg_assert_contains('<43300>', $text, 'what the goods are worth');
	pg_assert_same('', pg_return_refund_less_text(43300, 43300, $money), 'the whole amount');
	pg_assert_same('', pg_return_refund_less_text(45000, 43300, $money), 'shipping given back too');
	pg_assert_same('', pg_return_refund_less_text(0, 43300, $money), 'the money went back from the order screen');

	$text = pg_return_refund_less_text(10000, 43300, $money);
	pg_assert_contains('<33300>', $text, 'what the store would owe');
}

// The words stand on the return invoice screen, where the quantities are.
function test_return_refund_less_is_said_on_the_return_invoice()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/view_return.php');

	pg_assert_same(1, preg_match("/new liveform\('add_erp_return'\);.*?go\(/s", $source, $hand_off), 'the hand-off');
	pg_assert_contains('pg_return_refund_less_text(', $hand_off[0]);
	pg_assert_contains('pg_return_refund_less_worth((array) $refund_asked)', $hand_off[0], 'what the return invoice credits');
	pg_assert_contains("in_array(0, \$erp['quantities'], true)", $hand_off[0], 'the lines of kept parts are handed over with 0');
}

// A part of a set that came back later has no quantity box on that screen.
function test_return_refund_less_asks_for_no_lower_quantity_of_parts()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_refund_less.php');
	$money = function ($cents) {
		return '<' . $cents . '>';
	};

	pg_assert_contains('0.5', pg_return_refund_less_text(500, 1155, $money));
	$text = pg_return_refund_less_text(500, 1155, $money, true);
	pg_assert_same(false, strpos($text, '0.5'), 'nothing to lower');
	pg_assert_contains('<655>', $text);
	pg_assert_same('', pg_return_refund_less_text(1155, 1155, $money, true));
}

// 47.99 of goods, 35.98 paid by card and the rest by a gift card: the payment
// service gave back all it can, and 12.01 is still owed.
function test_return_refund_less_counts_what_a_gift_card_paid()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_refund_less.php');

	pg_assert_same(4799, pg_return_refund_less_worth(array('rest' => 4799, 'remaining' => 3598, 'suggested' => 3598, 'credit_remaining' => 9598)));
	pg_assert_same(3598, pg_return_refund_less_worth(array('rest' => 4799, 'remaining' => 3598, 'suggested' => 3598, 'credit_remaining' => 3598)), 'no more than the order holds');
	pg_assert_same(0, pg_return_refund_less_worth(array()));
}
