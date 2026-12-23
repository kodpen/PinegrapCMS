<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the balances' part of the move to another base currency
 * (includes/fn/base_move_balances.php): what a card, a commission and a
 * recurring commission profile get, that a card's line and mark are written
 * in the same statement, and how it is known whether a row was converted.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_balances.php');

// A shop that moved from USD to EUR at 0.8 on second 1000, its balances
// under way.
function base_move_balances_test_move(array $place = array(), array $more = array())
{
	$place += array('table' => 'gift_cards', 'before' => 50, 'tops' => array('gift_cards' => 100, 'commissions' => 200, 'recurring_commission_profiles' => 300));

	return $more + pg_base_move_record('USD', 'EUR', '0.80000000', 1000, array('balances' => $place, 'orders' => array('stage' => 'placed', 'before' => 40, 'top' => 90)));
}

function test_base_move_balances_run_first()
{
	pg_assert_same('balances', pg_base_move_parts()[0], 'a request that needs a balance waits for this part only');
}

// Amount and balance at the move's rate; nothing with money becomes 0, and a
// spent card stays spent.
function test_base_move_balances_writes_cards()
{
	$built = pg_base_move_balances_writes('gift_cards', array(
		array('id' => '9', 'amount' => '5000', 'balance' => '2500', 'user_id' => '0', 'moved' => '0'),
		array('id' => '8', 'amount' => '5000', 'balance' => '0', 'user_id' => '4', 'moved' => '0'),
		array('id' => '7', 'amount' => '1', 'balance' => '1', 'user_id' => '4', 'moved' => '0'),
		array('id' => '6', 'amount' => '5000', 'balance' => '2500', 'user_id' => '0', 'moved' => '0'),
		array('id' => '5', 'amount' => '5000', 'balance' => '2500', 'user_id' => '0', 'moved' => '31'),
	), base_move_balances_test_move());

	pg_assert_same(3, count($built['writes']), 'the same figures share a write');
	pg_assert_same(array(9, 6), $built['writes'][0]['ids'], 'a card with the mark is left out');
	pg_assert_same(array('amount' => 5000, 'balance' => 2500), $built['writes'][0]['was']);
	pg_assert_same(array('amount' => 4000, 'balance' => 2000), $built['writes'][0]['set']);
	pg_assert_same(array('amount' => 4000, 'balance' => 0), $built['writes'][1]['set']);
	pg_assert_same(array('amount' => 1, 'balance' => 1), $built['writes'][2]['set'], 'never 0 from an amount that was not');
	pg_assert_same(array('cards' => 3, 'credit' => 2), $built['counts'], 'a card a request converted is counted with the others');

	$again = pg_base_move_balances_writes('gift_cards', array(array('id' => '9', 'amount' => '5000', 'balance' => '2500', 'user_id' => '0', 'moved' => '0', 'again' => true)), base_move_balances_test_move());
	pg_assert_same(array(1, array()), array(count($again['writes']), $again['counts']), 'counted once');
}

// A currency without decimals holds whole units.
function test_base_move_balances_whole_units()
{
	$move = array('new' => 'JPY', 'rate' => '150.12345678') + base_move_balances_test_move();
	$built = pg_base_move_balances_writes('commissions', array(array('id' => '3', 'amount' => '1234')), $move);

	pg_assert_same(array('amount' => 185300), $built['writes'][0]['set']);
	pg_assert_true(!isset($built['writes'][0]['extra']), 'a commission has no notes and no lock');
	pg_assert_same(array('commissions' => 1), $built['counts']);
}

// The line is added in the statement that writes the amounts, only to a card
// without the mark.
function test_base_move_balances_card_statement()
{
	$move = base_move_balances_test_move();
	$write = array('table' => 'gift_cards', 'ids' => array(9), 'was' => array('amount' => 5000, 'balance' => 2500), 'set' => array('amount' => 4000, 'balance' => 2000), 'extra' => 'balances');
	$extra = pg_base_move_balances_extra($move, $write);

	pg_assert_same('[USD>EUR 1000]', $extra['token']);
	pg_assert_true(strpos($extra['text'], '25.00 USD') !== false, 'the balance before');
	pg_assert_true(substr($extra['text'], -strlen($extra['token'])) === $extra['token']);
	pg_assert_same('pg_gift_card_use_', $extra['lock']);
	pg_assert_same(array('pg_gift_card_use_9'), pg_gift_card_use_lock_names(array(array('gift_card_id' => 9, 'givex' => 0, 'user_id' => 0))), 'the lock a submit holds');

	list($sql, $params) = pg_base_move_write_query($write, $extra);
	pg_assert_same("UPDATE `gift_cards` SET `amount` = ?, `balance` = ?, `notes` = CONCAT(`notes`, IF(`notes` = '', '', '\n'), ?) WHERE id IN (9) AND `amount` = ? AND `balance` = ? AND INSTR(`notes`, ?) = 0", $sql);
	pg_assert_same(array('4000', '2000', $extra['text'], '5000', '2500', $extra['token']), $params);

	list($sql, $params) = pg_base_move_missed_query($write, $extra);
	pg_assert_true(strpos($sql, 'INSTR(`notes`, ?) = 0') !== false, 'a card converted and spent since is not missed');
	pg_assert_same(array($extra['token']), $params);

	pg_assert_same(null, pg_base_move_write_query($write, array('column' => 'notes; --') + $extra));
}

// A table is left only by a batch that found nothing: the ids to try again
// are always of the table the place names.
function test_base_move_balances_place()
{
	$place = base_move_balances_test_move()['places']['balances'];

	pg_assert_same(array('before' => 30) + $place, array('before' => 30) + pg_base_move_balances_next($place, 30, 1, false)['place']);
	pg_assert_same(30, pg_base_move_balances_next($place, 30, 1, false)['place']['before']);
	pg_assert_same('gift_cards', pg_base_move_balances_next($place, 50, 0, true)['place']['table'], 'a card a checkout holds keeps the table');

	$next = pg_base_move_balances_next($place, 50, 0, false);
	pg_assert_same(array('commissions', 200, false), array($next['place']['table'], $next['place']['before'], $next['done']));
	$next = pg_base_move_balances_next($next['place'], 200, 0, false);
	pg_assert_same('recurring_commission_profiles', $next['place']['table']);
	pg_assert_same(true, pg_base_move_balances_next($next['place'], 300, 0, false)['done']);
}

// Whether a row was converted is read from the record, for every place the
// job can stand at.
function test_base_move_balances_settled()
{
	$move = base_move_balances_test_move();

	pg_assert_same(true, pg_base_move_balances_settled($move, 'gift_cards', array(100)), 'made after the move was opened');
	pg_assert_same(true, pg_base_move_balances_settled($move, 'gift_cards', array(50, 99)), 'passed');
	pg_assert_same(false, pg_base_move_balances_settled($move, 'gift_cards', array(60, 49)), 'one of them not reached');
	pg_assert_same(false, pg_base_move_balances_settled($move, 'gift_cards'), 'the whole table');
	pg_assert_same(false, pg_base_move_balances_settled($move, 'commissions', array(150)), 'a table to come');
	pg_assert_same(true, pg_base_move_balances_settled($move, 'commissions', array(200)));

	$again = base_move_balances_test_move(array(), array('again' => array(60)));
	pg_assert_same(false, pg_base_move_balances_settled($again, 'gift_cards', array(60)), 'held by a checkout');
	pg_assert_same(true, pg_base_move_balances_settled($again, 'gift_cards', array(61)));

	$batch = base_move_balances_test_move(array(), array('batch' => array('writes' => array(array('ids' => array(49, 48))))));
	pg_assert_same(false, pg_base_move_balances_settled($batch, 'gift_cards', array(49)), 'being written');

	$later = base_move_balances_test_move(array('table' => 'commissions', 'before' => 200), array('again' => array(60)));
	pg_assert_same(true, pg_base_move_balances_settled($later, 'gift_cards'), 'the table is through');
	pg_assert_same(true, pg_base_move_balances_settled($later, 'gift_cards', array(60)), 'an id to try again is a commission\'s');

	$move['done']['balances'] = array();
	pg_assert_same(true, pg_base_move_balances_settled($move, 'recurring_commission_profiles'));
	pg_assert_same(false, pg_base_move_balances_settled(base_move_balances_test_move(array('tops' => array())), 'gift_cards'), 'nothing known: not to be spent');
}

// A third currency's rate on an order: rebased or not yet, by the record.
function test_base_move_order_reached()
{
	$move = base_move_balances_test_move();
	$order = array('id' => '30', 'status' => 'complete', 'order_date' => '900');

	pg_assert_same(false, pg_base_move_order_reached($move, $order), 'the balances run first');
	pg_assert_same(true, pg_base_move_order_reached($move, array('id' => '90') + $order), 'made after');
	pg_assert_same(true, pg_base_move_order_reached($move, array('order_date' => '1001') + $order), 'placed after');

	$move['done']['balances'] = array();
	pg_assert_same(true, pg_base_move_order_reached($move, array('id' => '40') + $order));
	pg_assert_same(false, pg_base_move_order_reached($move, array('id' => '39') + $order));
	pg_assert_same(false, pg_base_move_order_reached(array('again' => array(45)) + $move, array('id' => '45') + $order));
	pg_assert_same(null, pg_base_move_order_reached($move + array('batch' => array('writes' => array(array('ids' => array(30))))), $order), 'being written');

	$carts = $move;
	$carts['places']['orders']['stage'] = 'carts';
	pg_assert_same(false, pg_base_move_order_reached($carts, array('id' => '45') + $order), 'the carts come first');

	$move['done']['orders'] = array();
	pg_assert_same(true, pg_base_move_order_reached($move, $order));
}

// Points turned into credit while the settings are still of the old base are
// worth what they were: 1,000 points at 10 a dollar are 100 USD, 80 EUR.
function test_base_move_points_keep_their_worth()
{
	$old = array('rate' => 10.0, 'smallest' => 500);
	$moved = pg_credit_points_settings_moved($old, '0.80000000', 'EUR');

	pg_assert_same(10000, pg_credit_points_take(1000, $old['rate'], $old['smallest'])['value']);
	pg_assert_same(8000, pg_credit_points_take(1000, $moved['rate'], $moved['smallest'])['value']);
	pg_assert_same(400, $moved['smallest']);
	pg_assert_same($old, pg_credit_points_settings_moved($old, '', 'EUR'), 'no move: as they are');
	pg_assert_same(array('rate' => 0.0, 'smallest' => 0), pg_credit_points_settings_moved(array('rate' => 0.0, 'smallest' => 0), '0.8', 'EUR'), 'off stays off');
}

// A full batch in which every card has a write of its own fits config_text.
function test_base_move_balances_full_batch_fits_the_record()
{
	$rows = array();

	for ($i = 0; $i < PG_BASE_MOVE_BATCH; $i++) {
		$rows[] = array('id' => 4294967295 - $i, 'amount' => 4294967295 - $i, 'balance' => 4294967295 - $i, 'user_id' => '1', 'moved' => '0');
	}

	$built = pg_base_move_balances_writes('gift_cards', $rows, array('rate' => '0.99999999') + base_move_balances_test_move());
	pg_assert_same(PG_BASE_MOVE_BATCH, count($built['writes']), 'the widest case');
	pg_assert_true(strlen(pg_base_move_encode(base_move_balances_test_move(array(), array('batch' => $built)))) < 60000);
}
