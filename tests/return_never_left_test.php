<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the units of a return that staff say never left the shop
 * (includes/fn/return_never_left.php): what can be said of a line sent in
 * part, how the form's units part into two returns, and what the refund
 * counts when the answer no longer holds.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_never_left.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_refund_unsent.php');
require_once(__DIR__ . '/returns_only_sent_test.php');

// 30 maples ordered, $sent of them sent, $returned by earlier returns of
// which $unsent never left.
function return_never_left_test_line($sent, $returned = 0, $unsent = 0)
{
	return pg_units_to_send(array('order_date' => 1), array(array('id' => 1, 'quantity' => 30, 'shipped_quantity' => $sent, 'show_shipped_quantity' => 1,
		'returned' => $returned, 'recorded' => $returned, 'unsent' => $unsent)), 1, 90)[1];
}

function test_return_never_left_closes_the_rest_of_a_line()
{
	$line = return_never_left_test_line(15);
	pg_assert_same(0, pg_return_unsent_units($line, 15, array()), 'nothing said: the sent ones come back first');
	pg_assert_same(15, return_never_left_test_line(15, 15, 0)['to_send'], 'and the order waits on');

	$unsent = pg_return_unsent_units($line, 15, array(), true);
	pg_assert_same(15, $unsent);
	pg_assert_same(0, return_never_left_test_line(15, 15, $unsent)['to_send'], 'the order waits for none of them');

	// The fifteen that were sent come back later.
	pg_assert_same(0, pg_return_unsent_units(return_never_left_test_line(15, 15, 15), 15, array('returned' => 15, 'unsent' => 15)));
}

function test_return_never_left_the_refund_has_the_last_word()
{
	foreach (array(array(15, 15, 15), array(20, 15, 10), array(30, 15, 0), array(15, 20, 15), array(0, 30, 30)) as $case) {
		list($sent, $quantity, $expected) = $case;
		pg_assert_same($expected, pg_return_unsent_units(return_never_left_test_line($sent), $quantity, array(), true), json_encode($case));
	}

	// Ten of the fifteen were given up by a return refunded before.
	pg_assert_same(5, pg_return_unsent_units(return_never_left_test_line(15, 10, 10), 15, array('returned' => 10, 'unsent' => 10), true));
	pg_assert_same(null, pg_return_unsent_units(array('known' => false), 15, array(), true));

	$return = array('items' => array(array('order_item_id' => 1, 'quantity' => 15, 'name' => 'Maple', 'never_left' => true), array('order_item_id' => 2, 'quantity' => 3, 'name' => 'Oak', 'never_left' => false)));
	pg_assert_same('', pg_return_never_left_gone_text($return, array(1 => 15, 2 => 0)));
	pg_assert_contains('Maple: only 10 of the 15', pg_return_never_left_gone_text($return, array(1 => 10, 2 => 0)));
	pg_assert_same(array(1), pg_return_never_left_lines($return));
}

function test_return_never_left_what_can_be_said_of_a_line()
{
	$room = function ($sent, $held = 0, array $never = array(), array $line = array()) {
		return array_values(pg_return_never_left_room($line + return_never_left_test_line($sent), $held, $never));
	};

	pg_assert_same(array(15, 15, true), $room(15));
	pg_assert_same(array(30, 0, false), $room(0), 'nothing left: nothing to ask');
	pg_assert_same(array(0, 30, false), $room(30), 'all left');
	pg_assert_same(array(15, 5, true), $room(15, 10), 'ten of the sent ones are in a return');
	pg_assert_same(array(5, 15, true), $room(15, 10, array('units' => 10, 'open' => 10)), 'ten of the others are');
	pg_assert_same(array(0, 0, false), $room(15, 0, array(), array('known' => false)), 'nobody knows');
}

function test_return_never_left_parts_the_units_of_the_form()
{
	$lines = array(1 => array('id' => 1, 'name' => 'Maple'), 2 => array('id' => 2, 'name' => 'Oak'));
	$rooms = array(1 => array('most' => 15, 'with_buyer' => 15, 'asks' => true), 2 => array('most' => 0, 'with_buyer' => 4, 'asks' => false));
	$split = function ($quantity, $typed) use ($lines, $rooms) {
		$out = pg_return_never_left_split($lines, $rooms, array(1 => $quantity, 2 => '2'), array('never_left_1' => $typed, 'never_left_2' => '1'), array('.', ','));

		return $out['errors'] ? array_keys($out['errors']) : array($out['quantities'], $out['never_left']);
	};

	pg_assert_same(array(array(1 => '0', 2 => '2'), array(1 => 15)), $split('15', '15'));
	pg_assert_same(array(array(1 => '15', 2 => '2'), array(1 => 15)), $split('30', '15'), 'fifteen of each');
	pg_assert_same(array(array(1 => '20', 2 => '2'), array()), $split('20', ''), 'left empty: as before');
	pg_assert_same(array(array(1 => '15', 2 => '2'), array()), $split('15', '0'));
	pg_assert_same(array(array(1 => '15', 2 => '2'), array(1 => 5)), $split('20', '5'));

	foreach (array(array('20', '3'), array('20', '0'), array('15', '16'), array('30', '16'), array('5', 'five'), array('', '5')) as $wrong) {
		pg_assert_same(array('never_left_1'), $split($wrong[0], $wrong[1]), json_encode($wrong));
	}
}

function test_return_never_left_question_stands_on_a_line_sent_in_part_alone()
{
	$html = function ($asks, $wrong = false) {
		return pg_return_never_left_form_html(array('id' => 4), array('most' => 15, 'with_buyer' => 15, 'asks' => $asks),
			function ($field) { return '1"2'; }, function ($field) use ($wrong) { return $wrong; });
	};

	pg_assert_same('', $html(false));
	pg_assert_same('', pg_return_never_left_form_html(array('id' => 4), array(), 'strval', 'strlen'));
	pg_assert_contains('name="never_left_4" value="1&quot;2"', $html(true));
	pg_assert_contains('is-invalid', $html(true, true));
}

function test_return_never_left_is_written_checked_and_read()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$rooms = returns_only_sent_test_run('never_rooms');
	pg_assert_same(array('most' => 24, 'with_buyer' => 36, 'asks' => true), $rooms[11]);
	pg_assert_same(false, $rooms[12]['asks'], 'none of the lids was sent');

	$one = array(array(24, '24'));
	pg_assert_same(array(true, '', $one), returns_only_sent_test_run('never_24'));
	pg_assert_same(array(true, '', $one), returns_only_sent_test_run('never_again'), 'the same form twice');
	pg_assert_same(array(array(null, true)), returns_only_sent_test_run('never_loaded'), 'no figure of a refund before there is one');
	pg_assert_same(0, returns_only_sent_test_run('never_rooms_after')[11]['most']);
	pg_assert_same(36, returns_only_sent_test_run('never_customer_after')[11], 'the customer can return all that reached them');
	pg_assert_same(array(true, '', 48), returns_only_sent_test_run('never_beside'), 'units that came back, recorded right after');

	$rejected = returns_only_sent_test_run('never_rejected');
	pg_assert_same(array(24, 36), array($rejected[0]['most'], $rejected[1][11]), 'a rejected return says nothing');

	foreach (array('never_25' => 'at most 24', 'never_by_customer' => 'only the shop', 'never_sent_meanwhile' => 'at most 20') as $story => $text) {
		$refused = returns_only_sent_test_run($story);
		pg_assert_same(array(false, array()), array($refused[0], $refused[2]), $story);
		pg_assert_contains($text, $refused[1]);
	}

	list($left, $room, $items) = returns_only_sent_test_run('never_refunded');
	pg_assert_same(array(36, 0, array(array(24, false))), array($left[11], $room['most'], $items));
}
