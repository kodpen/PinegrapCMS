<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A press on a card of the assistant's talk while the talk is drawn again
 * (assets/js/pg_assistant_talk.js, pg_assistant_cards.js): its answer
 * reaches the card on the screen, and a sync with nothing new draws nothing.
 * The scripts run in node, tests/helpers/assistant_card_press.js.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// What each scenario left on the screen; null without node.
function assistant_card_press_test_run()
{
	static $result = false;

	if ($result === false) {
		$out = array();
		$code = 1;
		@exec('node ' . escapeshellarg(__DIR__ . '/helpers/assistant_card_press.js') . ' ' . escapeshellarg(dirname(__DIR__) . '/pinegrap/assets/js') . ' 2>&1', $out, $code);
		$result = ($code === 127) ? null : (array) json_decode(implode("\n", $out), true);
	}

	return $result;
}

function assistant_card_press_test_same($wanted)
{
	$seen = assistant_card_press_test_run();

	if ($seen === null) {
		return;
	}

	pg_assert_same('', $seen['error'] ?? '', 'the scripts ran');

	foreach ($wanted as $name => $value) {
		pg_assert_same($value, $seen[$name] ?? null, $name);
	}
}

function test_assistant_card_press_nothing_new_draws_nothing()
{
	assistant_card_press_test_same(array('nothing_new_keeps' => true, 'question_draws' => true));
}

function test_assistant_card_press_reaches_the_card_on_the_screen()
{
	assistant_card_press_test_same(array(
		'drawn_again' => true, 'buttons_off' => true, 'applied_shown' => true, 'applied_no_button' => true, 'focus_on_card' => true,
		'refusal_shown' => true, 'asked_off' => true, 'asked_shown' => true,
	));
}

function test_assistant_card_press_says_what_the_write_said()
{
	assistant_card_press_test_same(array('said_shown' => '5 units <b>went</b>.|Bookings. Open', 'said_read' => true, 'said_kept' => '5 units <b>went</b>.|Bookings. Open', 'said_gone_undone' => '',
		'undo_read' => 'pg_assistant_told_33', 'undo_silent' => ''));
}

function test_assistant_card_press_asks_with_its_sentence()
{
	assistant_card_press_test_same(array('asks_sentence' => 'Apply/It cannot be undone./danger', 'asks_bulk' => 'All 3?//primary', 'refused_sends_nothing' => true, 'plain_sent_at_once' => true));
}

function test_assistant_card_press_one_row_asks_its_own_sentence()
{
	assistant_card_press_test_same(array('row_asks' => 'Apply/It stays issued./danger', 'row_waits' => true, 'row_no_sends_nothing' => true, 'row_yes_sends' => 'apply_row:1',
		'row_out_at_once' => 'take_out:1', 'row_plain_at_once' => 'apply_row:3'));
}

function test_assistant_card_press_apply_all_and_leave()
{
	assistant_card_press_test_same(array('all_off' => true, 'all_shown' => true, 'row_follows' => true, 'leave_off' => true, 'leave_said' => true));
}

function test_assistant_card_press_bulk_change_goes_on()
{
	assistant_card_press_test_same(array('slice_asked' => 1, 'slice_one_call' => 1, 'slice_next' => 2));
}
