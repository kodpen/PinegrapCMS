<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what refunded units had given the buyer, taken back with their
 * money (includes/fn/order_refund_rights.php): folder access, membership
 * days and gift cards, a part and then the rest, the same unit by lines and
 * by a return, what other orders and staff gave, a used card, a checkout or
 * a payment service in between, and what the refund dialog says before.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/order_refund_rights.php');

// Days left of the two folders and the membership ('' no end, null no
// access), and the last day of each card (-1: stopped).
function order_refund_rights_test_left($run)
{
	return array($run['lessons'], $run['patterns'], $run['member'], $run['cards']);
}

function test_order_refund_rights_of_each_kind_of_line()
{
	$run = pg_test_order_refund_rights();

	if ($run === null) {
		return;
	}

	$cards = array('', 300, '');
	$expected = array(
		'goods'          => array(60, '', 60, $cards),
		'folder_part'    => array(30, '', 60, $cards),
		'folder_all'     => array(0, '', 60, $cards),
		'folder_endless' => array(60, null, 60, $cards),
		'member_part'    => array(60, '', 30, $cards),
		'member_all'     => array(60, '', 0, $cards),
		'card'           => array(60, '', 60, array('', 300, -1)),
		'cards'          => array(60, '', 60, array(-1, -1, -1)),
		'shipping'       => array(60, '', 60, $cards),
	);

	foreach ($expected as $name => $left) {
		pg_assert_same(true, $run['lines'][$name]['ok'], $name);
		pg_assert_same($left, order_refund_rights_test_left($run['lines'][$name]), $name);
		pg_assert_same(true, $run['lines'][$name]['untouched'], $name . ': the dialog changes nothing');
	}
}

function test_order_refund_rights_said_before_the_press()
{
	$run = pg_test_order_refund_rights();

	if ($run === null) {
		return;
	}

	$texts = function ($name) use ($run) { return $run['lines'][$name]['box']['texts']; };

	pg_assert_same(array(), $texts('goods'), 'nothing goes back, nothing is said');
	pg_assert_same(array(), $texts('shipping'));
	pg_assert_same(array('Access to the folder Patterns ends now.'), $texts('folder_endless'));
	pg_assert_contains('Access to the folder Lessons ends on ', $texts('folder_part')[0]);
	pg_assert_contains(', 30 day(s) earlier.', $texts('folder_part')[0]);
	pg_assert_contains(', 60 day(s) earlier.', $texts('member_all')[0]);
	pg_assert_same(array('The gift card ****-****-****-0003 for three@example.test stops working.'), $texts('card'));
	pg_assert_same(3, count($texts('cards')), 'a line each');
	pg_assert_contains('60 day(s) earlier', $run['one_folder']['box']['texts'][0], 'two lines on one folder are one sentence');
	pg_assert_same(1, count($run['one_folder']['box']['texts']));
	pg_assert_contains('do not match', $run['unmatched']['texts'][0]);
	pg_assert_contains('names no line', $run['amount_text']);
	pg_assert_same('', $run['amount_text_none'], 'an order of goods says nothing');
}

function test_order_refund_rights_each_unit_once()
{
	$run = pg_test_order_refund_rights();

	if ($run === null) {
		return;
	}

	pg_assert_same(array(0, '', 0, array(-1, -1, -1)), order_refund_rights_test_left($run['rest']), 'a part, then the rest');
	pg_assert_same(array(30, 30), array($run['lines_then_recorded']['lessons'], $run['lines_then_recorded']['member']), 'by lines, then recorded on a return with 0');
	pg_assert_same(0, $run['then_paid']['lessons'], 'a return that paid is another unit');
	pg_assert_same(array(30, 30), array($run['recorded']['lessons'], $run['recorded']['member']), 'recorded alone takes its unit');
	pg_assert_same(array(30, 30), array($run['recorded_then_lines']['lessons'], $run['recorded_then_lines']['member']), 'and by lines afterwards nothing more');
	pg_assert_same(array(array(1, 1), array(1)), array_map(function ($list) { return array_map('intval', $list); }, $run['cancel_takes']), 'a cancel takes the units still held');
	pg_assert_same(-10, $run['ran_out']['lessons'], 'the kept unit ended ten days ago, and the row says so');
	pg_assert_same(array('Access to the folder Lessons ends now.'), $run['ran_out']['box']['texts']);
	pg_assert_same(true, $run['profile_running']);
	pg_assert_same(false, $run['profile_ended'], 'the days ended with their recurring profile');
}

function test_order_refund_rights_what_others_gave_stays()
{
	$run = pg_test_order_refund_rights();

	if ($run === null) {
		return;
	}

	pg_assert_same(array(30, '', 30), array($run['two_orders']['lessons'], $run['two_orders']['patterns'], $run['two_orders']['member']), 'another order\'s folder and days');
	pg_assert_same(30, $run['sale_of_the_contact']['lessons'], 'a counter sale of the account\'s contact, whoever holds its rights');
	pg_assert_same(array(60, 30), array($run['guest']['lessons'], $run['guest']['member']), 'without an account the contact\'s days alone');
	pg_assert_same(array(60, ''), array($run['by_staff']['lessons'], $run['by_staff']['member']), 'editing rights and a membership without an end');
	pg_assert_same(array(30, ''), array($run['closed_folder']['lessons'], $run['closed_folder']['patterns']), 'a folder whose rights are not an order\'s to take');
	pg_assert_same(1, count($run['closed_folder']['box']['texts']), 'nor does the dialog name it');
	pg_assert_same(array('', 300, -1), $run['earlier']['cards'], 'a card kept by an earlier refund is not taken with this one');
}

function test_order_refund_rights_a_used_card()
{
	$run = pg_test_order_refund_rights();

	if ($run === null) {
		return;
	}

	$used = $run['used_all'];
	pg_assert_same(array(false, 'gift_card_spent', 'lines', 0), array($used['ok'], $used['code'], $used['field'], $used['calls']), 'refused before the service is asked');
	pg_assert_contains('****-****-****-0003', $used['error'], 'the card is named');
	pg_assert_same($used['error'], $used['box']['refusal'], 'the dialog says the same');
	pg_assert_same(array(-1, -1, ''), $run['used_rest']['cards'], 'the two unused cards of the line are refunded');
	pg_assert_same('gift_card_spent', $run['used_last']['code']);
	pg_assert_same('gift_card_spent', $run['meanwhile_spent']['code'], 'spent while the refund waited for the card');
	pg_assert_same(0, $run['meanwhile_spent']['calls']);
	pg_assert_same(array('gift_card_busy', 'lines', 0), array($run['busy']['code'], $run['busy']['field'], $run['busy']['calls']), 'a checkout holds the card');
	pg_assert_same('gift_card_busy', $run['meanwhile_other']['code'], 'another card than the one locked');
}

function test_order_refund_rights_cards_are_stopped_while_the_service_is_asked()
{
	$run = pg_test_order_refund_rights();

	if ($run === null) {
		return;
	}

	pg_assert_same(array('GET refund', 'GET pg_gift_card_use_3', 'RELEASE pg_gift_card_use_3', 'RELEASE refund'), $run['asked'][0]['locks'], 'the checkout\'s own lock');
	pg_assert_same(array(array(100, array('', 300, -1))), $run['asked'][1], 'expired before the money moves');

	foreach (array('refused', 'unclear') as $name) {
		pg_assert_same($name, $run[$name]['code']);
		pg_assert_same(array(array(400, array(-1, -1, -1))), $run[$name]['asked']);
		pg_assert_same(array(60, '', 60, array('', 300, '')), order_refund_rights_test_left($run[$name]), $name . ': everything stays');
		pg_assert_same(array(), $run[$name]['notes']);
	}
}

function test_order_refund_rights_cards_of_a_line()
{
	$run = pg_test_order_refund_rights();

	if ($run === null) {
		return;
	}

	pg_assert_same(true, $run['not_made']['ok'], 'cards that were not made need nothing');
	pg_assert_same(array('lines:11=2'), $run['not_made']['notes']);
	pg_assert_same(array('', -1, -40), $run['expired'][0]['cards'], 'a valid card goes before an expired one');
	pg_assert_same(array(-1, -1, -40), $run['expired'][1]['cards'], 'an expired card keeps its date');
	pg_assert_same(array('gift-cards:2 lines:11=1', 'gift-cards:1,3 lines:11=2'), $run['expired'][1]['notes']);
	pg_assert_same(array(2, 1, 3), $run['stopped_ids'], 'what a restore leaves stopped');
	pg_assert_contains('It had no expiration date.', $run['card_note'][0]);
}

// The markers of one note do not read each other.
function test_order_refund_rights_note_markers()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_rights.php');

	$note = 'Reward points taken back: 4 ' . pg_order_refund_cards_marker(array(array('id' => '12'), array('id' => '15'))) . ' lines@5:1=2 points-lines:31=2';
	pg_assert_same(array(12, 15), pg_order_refund_cards_noted(array($note, 'lines:3=1', 'Return request #4')));
	pg_assert_same(array(31 => 2), pg_credit_points_screen_noted(array($note)));
	pg_assert_same('', pg_order_refund_cards_marker(array()));
	pg_assert_same(array(1 => 3, 2 => 2), pg_credit_points_units_back(array(1 => array('paid' => 1, 'screen' => 2, 'recorded' => 1), 2 => array('recorded' => 2))));

	// The API names the two refusals of a card, which its general answer
	// passes on as they are.
	$schema = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
	pg_assert_contains('gift_card_spent (', $schema);
	pg_assert_contains('gift_card_busy (', $schema);

	$restore = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	pg_assert_contains('in_array((int) $expired_gift_card[\'id\'], $refunded_gift_cards, true)', $restore);
}

// A refund settled while its order was cancelled names its lines and no
// cards, which the cancellation had expired: a restore leaves as many stopped.
function test_order_refund_rights_cards_refunded_while_cancelled()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_rights.php');

	$card = function ($id, $item, $number, $balance = 1000) {
		return array('id' => $id, 'order_item_id' => $item, 'quantity_number' => $number, 'amount' => 1000, 'balance' => $balance, 'expiration_date' => '2026-12-30');
	};
	$cards = array($card(1, 11, 1), $card(2, 11, 2), $card(3, 12, 1));
	$ids = function ($notes, $kept, $of = null, $day = '2026-12-31') use ($cards) {
		return pg_order_refund_cards_unmarked(($of === null) ? $cards : $of, array_map(function ($note) use ($day) {
			return array('notes' => $note, 'day' => $day);
		}, $notes), $kept, '2026-12-31');
	};

	pg_assert_same(array(2), $ids(array('lines:11=1'), array(11 => 1, 12 => 1)), 'the last unit\'s card');
	pg_assert_same(array(2, 1, 3), $ids(array('lines:11=1', 'lines:11=1', 'lines:12=1'), array(11 => 0, 12 => 0)), 'one refund after the other');
	pg_assert_same(array(), $ids(array('gift-cards:9 lines:11=1'), array(11 => 1, 12 => 1)), 'a refund that names its cards');
	pg_assert_same(array(), $ids(array(), array(11 => 2, 12 => 1)), 'no refund');
	pg_assert_same(array(), $ids(array('lines:12=1'), array(12 => 0), array($card(3, 12, 1, 200))), 'a used card is nobody\'s to take');
	pg_assert_same(array(), $ids(array('lines:11=1'), array(11 => 1), null, '2026-12-30'), 'valid on the day of the refund, which kept it');
	pg_assert_contains('pg_order_refund_cards_unmarked(', pg_test_function_source('pg_order_refund_cards_stopped_ids'));
}

// The list cancels without the order's box, so what was already spent from
// the cards the orders sold is said with the outcome, in one sentence.
function test_order_refund_rights_used_cards_of_cancelled_orders()
{
	pg_assert_same('', pg_order_cancelled_cards_spent_text(array()), 'no card was used');

	$text = pg_order_cancelled_cards_spent_text(array(
		array('id' => 7, 'order_number' => '1004', 'spent' => '3668'),
		array('id' => 4, 'order_number' => '1001', 'spent' => '5000'),
	));
	pg_assert_contains('#1004, #1001', $text, 'the orders by their numbers');
	pg_assert_contains(pg_order_log_money(8668), $text, 'and the sum');

	foreach (array('edit_orders.php' => '$bulk_cancelled_ids', 'cancel_order.php' => 'array($order_id)') as $file => $ids) {
		pg_assert_contains('pg_order_cancelled_cards_spent(' . $ids . ')', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}
