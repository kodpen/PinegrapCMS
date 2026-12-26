<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the poll a guest reads on the guest page (ws_guest_poll_view()
 * in includes/workspace/guests.php): a poll taken back or past its closing
 * time takes no vote, and the "Other" row carries what the page needs to ask
 * for the guest's own words, which the vote requires.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Function definitions only: nothing in this file runs a query when loaded.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/guests.php');

function ws_guest_poll_view_test_poll($extra = array())
{
	return $extra + array(
		'id'        => 7,
		'multiple'  => false,
		'closed'    => false,
		'closes'    => '',
		'closes_at' => 0,
		'withdrawn' => false,
		'voters'    => 1,
		'voted'     => true,
		'options'   => array(
			array('id' => 1, 'label' => 'Yes', 'count' => 0, 'mine' => false, 'leading' => false, 'voters' => array(), 'other' => false, 'my_text' => ''),
			array('id' => 2, 'label' => 'Other', 'count' => 1, 'mine' => true, 'leading' => true,
				'voters' => array(array('name' => 'Ada', 'text' => 'Later')), 'other' => true, 'my_text' => 'Later'),
		),
	);
}

function test_ws_guest_poll_view_open_poll_takes_a_vote()
{
	$view = ws_guest_poll_view(ws_guest_poll_view_test_poll(), false, 1000);

	pg_assert_false($view['closed'], 'an open poll is open');
	pg_assert_false($view['withdrawn'], 'not taken back');
	pg_assert_false($view['readonly'], 'a person\'s poll is voted in');
}

function test_ws_guest_poll_view_taken_back_poll_takes_no_vote()
{
	$view = ws_guest_poll_view(ws_guest_poll_view_test_poll(array('withdrawn' => true)), false, 1000);

	pg_assert_true($view['withdrawn'], 'the page is told it was taken back');
	pg_assert_true($view['readonly'], 'a taken-back poll is drawn without choices');
}

function test_ws_guest_poll_view_poll_past_its_time_reads_closed()
{
	$view = ws_guest_poll_view(ws_guest_poll_view_test_poll(array('closes_at' => 900)), false, 1000);

	pg_assert_true($view['closed'], 'past closes_at it is closed, as the vote refuses it');

	$later = ws_guest_poll_view(ws_guest_poll_view_test_poll(array('closes_at' => 2000)), false, 1000);
	pg_assert_false($later['closed'], 'before closes_at it stays open');
}

function test_ws_guest_poll_view_other_row_carries_the_guests_words()
{
	$view = ws_guest_poll_view(ws_guest_poll_view_test_poll(), false, 1000);

	pg_assert_false($view['options'][0]['other'], 'a plain option');
	pg_assert_true($view['options'][1]['other'], 'the "Other" row is marked');
	pg_assert_same('Later', $view['options'][1]['my_text'], 'the guest\'s own words fill the field again');
	pg_assert_same(array('Ada'), $view['options'][1]['voters'], 'voters by name only');
}

function test_ws_guest_poll_view_agent_poll_is_read_only()
{
	$view = ws_guest_poll_view(ws_guest_poll_view_test_poll(), true, 1000);

	pg_assert_true($view['readonly'], 'an agent\'s poll asks the team');
}

function test_ws_guest_messages_builds_the_poll_through_the_view()
{
	$reflection = new ReflectionFunction('ws_guest_messages');
	$lines = file($reflection->getFileName());
	$source = implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));

	pg_assert_contains('ws_guest_poll_view(', $source);
}

function test_workspace_guest_js_sends_the_other_words()
{
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_guest.js');

	pg_assert_contains('other_text', $js);
	pg_assert_contains('poll.withdrawn', $js);
	pg_assert_contains("var field = el('textarea', 'pg-input pg-guest-words');", $js, 'the words may take several lines');
	pg_assert_contains('field.maxLength = 255;', $js);
}

function test_ws_guest_poll_view_question_is_called_a_question()
{
	pg_assert_false(ws_guest_poll_view(ws_guest_poll_view_test_poll(array('withdrawn' => true)), false, 1000)['question'], 'a person asked a poll');
	pg_assert_true(ws_guest_poll_view(ws_guest_poll_view_test_poll(array('withdrawn' => true, 'agent_question' => true)), true, 1000)['question'], 'an application asked a question');

	$js = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/assets/js/workspace_guest.js');
	pg_assert_contains("poll.question ? 'question_taken_back' : 'poll_taken_back'", $js);
}
