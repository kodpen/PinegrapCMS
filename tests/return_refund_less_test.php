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
	pg_assert_contains("\$refund_asked['suggested']", $hand_off[0], 'the figure the card showed');
}
