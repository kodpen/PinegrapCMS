<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the locks the checkout's submit takes on the gift cards and the
 * store credit an order spends (includes/fn/store_credit.php): one per card
 * of this system and one per customer whose credit the order spends, taken
 * before the balances are read.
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

function test_gift_card_use_lock_names_one_per_card_and_credit_owner()
{
	$cards = array(
		array('gift_card_id' => '12', 'givex' => '0', 'user_id' => '0'),
		array('gift_card_id' => '9', 'givex' => '0', 'user_id' => '41'),
		array('gift_card_id' => '3', 'givex' => '0', 'user_id' => '41'),
	);

	pg_assert_same(
		array('pg_gift_card_use_12', 'pg_gift_card_use_3', 'pg_gift_card_use_9', 'pg_store_credit_use_41'),
		pg_gift_card_use_lock_names($cards),
		'each card, and the owner of the two credit cards once, sorted');
}

function test_gift_card_use_lock_names_leave_out_givex_and_missing_cards()
{
	$cards = array(
		array('gift_card_id' => '0', 'givex' => '1', 'user_id' => '0'),
		array('gift_card_id' => '0', 'givex' => '0', 'user_id' => '0'),
		array('gift_card_id' => '5', 'givex' => '0'),
	);

	pg_assert_same(array('pg_gift_card_use_5'), pg_gift_card_use_lock_names($cards), 'a Givex card has no balance here; a row without a card id or owner adds no lock');
	pg_assert_same(array(), pg_gift_card_use_lock_names(array()), 'no cards');
}

function test_gift_card_use_lock_names_repeat_once()
{
	$cards = array(
		array('gift_card_id' => 7, 'givex' => 0, 'user_id' => 2),
		array('gift_card_id' => 7, 'givex' => 0, 'user_id' => 2),
	);

	pg_assert_same(array('pg_gift_card_use_7', 'pg_store_credit_use_2'), pg_gift_card_use_lock_names($cards));
}

// The submit takes the locks before it reads the balances it then charges
// against, so a second checkout with the same card waits and reads what is
// left after the first one.
function test_gift_card_use_lock_taken_before_balances_are_read()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php');
	$lock = strpos($source, 'pg_order_gift_card_use_lock(');
	$read = strpos($source, "FROM gift_cards\n                        WHERE id = '\" . \$applied_gift_card['gift_card_id']");

	pg_assert_true($lock !== false, 'the submit locks the cards');
	pg_assert_true($read !== false, 'the balance read is where the test looks for it');
	pg_assert_true($lock < $read, 'the lock comes before the balance read');
}
