<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the line "This cannot be undone, so it is asked." on a change
 * card left to the person under a leave (includes/workspace/
 * assistant_talk_cards.php): a card still waiting keeps it after "Apply
 * all" or a decision on another card, a decided card has none, and every
 * response that sends cards back sets it through the one helper.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_view.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function pg_test_asks_card($id, $status)
{
	return array('id' => $id, 'status' => $status, 'can_apply' => $status === 'pending', 'can_dismiss' => $status === 'pending');
}

function test_talk_cards_asks_after_apply_all()
{
	$line = 'This cannot be undone, so it is asked.';
	// After "Apply all": card 7 was left to the person and still waits,
	// cards 5 and 6 were applied.
	$after = ws_talk_cards_asks(array(pg_test_asks_card(5, 'applied'), pg_test_asks_card(6, 'applied'), array('lasting' => true) + pg_test_asks_card(7, 'pending')), array(7));

	pg_assert_same($line, $after[2]['asks'], 'a card left to the person keeps its line after Apply all');
	pg_assert_same('', $after[0]['asks'], 'an applied card has none');
	pg_assert_same('', $after[1]['asks']);
}

function test_talk_cards_asks_after_single_decision()
{
	$line = 'This cannot be undone, so it is asked.';
	// Card 5 dismissed by itself; card 7 still waits under the leave.
	$after = ws_talk_cards_asks(array(pg_test_asks_card(5, 'dismissed'), array('lasting' => true) + pg_test_asks_card(7, 'pending')), array(7));

	pg_assert_same($line, $after[1]['asks'], 'a waiting card keeps its line after a decision on another card');
	pg_assert_same('', $after[0]['asks'], 'the decided card has none');
}

function test_talk_cards_asks_decided_and_design_cards()
{
	$after = ws_talk_cards_asks(array(pg_test_asks_card(7, 'applied'), pg_test_asks_card(8, 'pending'), array('id' => 'd-1-2', 'status' => 'pending')), array(7));

	pg_assert_same('', $after[0]['asks'], 'a card decided in the same step loses its line');
	pg_assert_same('', $after[1]['asks'], 'a card not left to the person has none');
	pg_assert_same(false, array_key_exists('asks', $after[2]), 'a design proposal card is left as it is');
}

function test_talk_cards_asks_one_source()
{
	// The talk's first draw and the cards a decision sends back read the
	// same helper, so the line cannot drift between them.
	pg_assert_contains('ws_talk_cards_asks(', pg_test_function_source('ws_talk_extras'));
	pg_assert_contains('ws_talk_cards_asks(', pg_test_function_source('ws_talk_answer_cards'));
	pg_assert_contains('ws_talk_answer_leave(', pg_test_function_source('ws_talk_answer_cards'));
	pg_assert_contains('ws_talk_answer_cards(', pg_test_function_source('ws_talk_decide'));
	pg_assert_contains('ws_talk_answer_cards(', pg_test_function_source('ws_talk_decide_all'));
	pg_assert_contains("ws_talk_leave_lines(", pg_test_function_source('ws_talk_answer_leave'));
}
