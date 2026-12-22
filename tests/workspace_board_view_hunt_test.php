<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the channel Board view (assets/js/workspace_board_channel.js):
 * where the keyboard's focus goes when the board is drawn again, and a card
 * picked up with Space that the keyboard leaves.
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

function workspace_board_view_hunt_js()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_channel.js');
}

// The body of one function of the board script, up to the next one.
function workspace_board_view_hunt_function($name)
{
	$js = workspace_board_view_hunt_js();
	$start = strpos($js, '    function ' . $name . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($js, "\n    function ", $start + 10);

	return substr($js, $start, ($end === false) ? strlen($js) : ($end - $start));
}

function test_workspace_board_view_hunt_focus_comes_back_only_to_a_focused_card()
{
	$js = workspace_board_view_hunt_js();
	$draw = workspace_board_view_hunt_function('draw');

	// A card clicked once was remembered for good: every new reading (the
	// search typed, a figure pressed, a live change) put the focus back on
	// it, so the next keys typed in the search went to the card.
	pg_assert_contains('var hadFocus = focusedCard(pane);', $draw, 'the card to focus again is the one focused as the board is drawn');
	pg_assert_false(strpos($js, 'self.focusKey') !== false, 'no card is remembered once the focus has left it');

	$helper = workspace_board_view_hunt_function('focusedCard');

	pg_assert_contains('document.activeElement', $helper, 'the focused element is read at the time of drawing');
	pg_assert_contains("getAttribute('data-ws-cb-card')", $helper, 'only a card of this board counts');
}

function test_workspace_board_view_hunt_a_lifted_card_left_is_put_back()
{
	$card = workspace_board_view_hunt_function('cardNode');
	$draw = workspace_board_view_hunt_function('draw');

	// A card picked up with Space and then left with the mouse stayed
	// "lifted": the board stopped taking live changes (stamp() waits while
	// a card is in hand) until the page was loaded again.
	pg_assert_contains("card.addEventListener('blur'", $card, 'a lifted card that loses the focus is put back');
	pg_assert_contains('putBack(self, card)', $card, 'the blur cancels the move as Esc does');
	pg_assert_contains('self.lifted = null;', $draw, 'a new drawing holds no card in hand');
}
