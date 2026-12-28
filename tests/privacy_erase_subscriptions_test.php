<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A person's store-run subscriptions in the personal data erasure and
 * export: the erasure ends every one of them, asks the payment service to
 * forget each stored card once and clears the card and the account from the
 * row, so the renewal job charges nobody's card after the person is gone;
 * the export lists them without the card's reference.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function privacy_erase_subscriptions_test_source($name)
{
	$function = new ReflectionFunction($name);
	$lines = file($function->getFileName());

	return implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));
}

// The entry finds the person's subscriptions by account and by order, and
// clears the stored card and the account; it runs before the account goes.
function test_privacy_erase_subscriptions_entry()
{
	$tables = pg_privacy_erase_tables();

	pg_assert_true(isset($tables['subscriptions']), 'subscriptions are erased');
	pg_assert_same(array('user_id' => 'user_ids', 'order_id' => 'order_ids'), $tables['subscriptions']['find'], 'by account or order');
	pg_assert_same('anonymise', $tables['subscriptions']['action'], 'the row stays with its orders');
	pg_assert_same(array('card_ref' => '', 'card_last4' => '', 'user_id' => 0, 'address_book_id' => null, 'line_answers' => null), $tables['subscriptions']['fields'], 'card, account, chosen address and own form answers cleared');

	$order = array_keys($tables);
	pg_assert_true(array_search('subscriptions', $order, true) < array_search('user', $order, true), 'before the account goes');
	pg_assert_true(array_search('subscriptions', $order, true) < array_search('orders', $order, true), 'before the orders that find them');

	pg_assert_true(isset(pg_privacy_erase_labels()['subscriptions']), 'the erase screen names it');
	pg_assert_true(isset(pg_privacy_inventory()['subscriptions']), 'the inventory has the table');
}

// Every card a running subscription holds is forgotten once, an ended row's
// and an empty reference never. Two rows with one card hold different sealed
// text, as each sealing has its own vector: the opened card tells them apart.
function test_privacy_erase_subscription_card()
{
	$rows = array(
		array('id' => 1, 'status' => 'active', 'driver' => 'stripe', 'card_ref' => 'x1', 'plain' => 'A'),
		array('id' => 2, 'status' => 'paused', 'driver' => 'stripe', 'card_ref' => 'x2', 'plain' => 'A'),
		array('id' => 3, 'status' => 'past_due', 'driver' => 'iyzico', 'card_ref' => 'x3', 'plain' => 'B'),
		array('id' => 4, 'status' => 'ended', 'driver' => 'iyzico', 'card_ref' => 'x4', 'plain' => 'C'),
		array('id' => 5, 'status' => 'cancelled', 'driver' => 'iyzico', 'card_ref' => 'x5', 'plain' => 'D'),
		array('id' => 6, 'status' => 'active', 'driver' => 'iyzico', 'card_ref' => '', 'plain' => ''),
		array('id' => 7, 'status' => 'active', 'driver' => 'iyzico', 'card_ref' => 'x7', 'plain' => 'A'),
		array('id' => 8, 'status' => 'active', 'driver' => 'iyzico', 'card_ref' => 'x8', 'plain' => ''),
		array('id' => 9, 'status' => 'active', 'driver' => 'iyzico', 'card_ref' => 'x9', 'plain' => ''),
	);
	$cards = array();

	foreach ($rows as $row) {
		$card = pg_privacy_erase_subscription_card($row, $row['plain']);

		if (($card !== '') && !isset($cards[$card])) {
			$cards[$card] = $row['id'];
		}
	}

	pg_assert_same(array(1, 3, 5, 7, 8, 9), array_values($cards), 'one per driver and card, each one that cannot be opened by itself');
}

// The step ends the rows under the renewal job's lock, without the
// subscription mails, and leaves no charge date.
function test_privacy_erase_subscriptions_step()
{
	pg_assert_true(function_exists('_pg_privacy_erase_apply_subscriptions'), 'the entry has its own write');

	$source = privacy_erase_subscriptions_test_source('_pg_privacy_erase_apply_subscriptions');

	pg_assert_contains("'subscription_cancel'", $source, 'the service forgets the card');
	pg_assert_contains('pg_privacy_erase_subscription_card($row, pg_subscription_card_ref_open(', $source, 'once per card');
	pg_assert_true(strpos($source, "GET_LOCK('") < strpos($source, 'SELECT * FROM subscriptions'), 'the row is read inside the lock: a renewal that held it may have replaced the card');
	pg_assert_contains("status = 'ended'", $source, 'the subscription ends');
	pg_assert_contains('next_charge_at = 0', $source, 'nothing is due any more');
	pg_assert_contains("GET_LOCK('", $source, 'under the renewal lock');
	pg_assert_contains("RELEASE_LOCK('", $source);
	pg_assert_contains("'status_ended'", $source, 'the history says it ended');
	pg_assert_false(strpos($source, 'pg_subscription_set_status(') !== false, 'no mail to the person being erased');
	pg_assert_contains("_pg_privacy_erase_write('subscriptions'", $source, 'then the fields are cleared');
}

// The export lists the person's subscriptions without the stored card.
function test_privacy_export_subscriptions_section()
{
	$sections = array_keys(pg_privacy_export_sections());
	pg_assert_true(in_array('subscriptions', $sections, true), 'the export has the section');
	pg_assert_same(array_search('gift_cards', $sections, true) + 1, array_search('subscriptions', $sections, true), 'after gift cards');

	$sql = pg_privacy_export_subscriptions_sql(array(4, 5), array(9));

	pg_assert_contains('`user_id` IN (4, 5)', $sql, 'by account');
	pg_assert_contains('`order_id` IN (9)', $sql, 'or by order');
	pg_assert_contains('card_last4', $sql, 'the card\'s last digits are the person\'s');
	pg_assert_false(strpos($sql, 'card_ref') !== false, 'the stored card reference is never read');
	pg_assert_false(strpos($sql, '*') !== false, 'named columns only');

	pg_assert_same('', pg_privacy_export_subscriptions_sql(array(), array()), 'nothing to look for');
}
