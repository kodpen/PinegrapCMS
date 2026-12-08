<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what people do to a message (interact.php): a poll's result
 * counted with the room's guests, ticks that follow their items through an
 * edit with who gave them, a deleted poll that takes no vote and writes no
 * result, a tick refused in an earlier version of the conversation, and a
 * poll of an earlier version that its time does not close.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/interact.php');

function ws_interact_test_source($function)
{
	$reflection = new ReflectionFunction($function);
	$lines = file($reflection->getFileName());

	return implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
}

// Each guest of the room is a voter of their own: guest votes carry user_id 0.
function test_ws_poll_result_tally_counts_guests_apart()
{
	$labels = array(1 => 'Tea', 2 => 'Coffee');
	$votes = array(
		array('option_id' => 1, 'user_id' => 4, 'guest_id' => 0),
		array('option_id' => 1, 'user_id' => 0, 'guest_id' => 7),
		array('option_id' => 1, 'user_id' => 0, 'guest_id' => 8),
		array('option_id' => 2, 'user_id' => 5, 'guest_id' => 0),
	);

	$tally = ws_poll_result_tally($labels, $votes);

	pg_assert_same(array(1 => 3, 2 => 1), $tally['counts'], 'votes per option');
	pg_assert_same(4, $tally['voters'], 'two guests are two voters');
	pg_assert_same(3, $tally['top'], 'the most votes');
	pg_assert_same(array('Tea'), $tally['winners'], 'one winner');
}

function test_ws_poll_result_tally_multiple_and_tie()
{
	$labels = array(1 => 'A', 2 => 'B', 3 => 'C');
	$votes = array(
		array('option_id' => 1, 'user_id' => 4, 'guest_id' => 0),
		array('option_id' => 2, 'user_id' => 4, 'guest_id' => 0),
		array('option_id' => 2, 'user_id' => 6, 'guest_id' => 0),
		array('option_id' => 1, 'user_id' => 6, 'guest_id' => 0),
		// A vote for an option no longer listed counts for nothing.
		array('option_id' => 9, 'user_id' => 8, 'guest_id' => 0),
	);

	$tally = ws_poll_result_tally($labels, $votes);

	pg_assert_same(array(1 => 2, 2 => 2, 3 => 0), $tally['counts'], 'votes per option');
	pg_assert_same(2, $tally['voters'], 'a person voting twice is one voter');
	pg_assert_same(array('A', 'B'), $tally['winners'], 'a tie, in the options\' order');

	$none = ws_poll_result_tally($labels, array());
	pg_assert_same(0, $none['voters'], 'nobody voted');
	pg_assert_same(array(), $none['winners'], 'no winner without a vote');
}

// The ticks follow their items with the guest or application that gave them.
function test_ws_checks_remap_rows_keeps_who_ticked()
{
	$old = "- [ ] One\n- [ ] Two\n- [ ] Three";
	$new = "- [ ] Three\n- [ ] One\n- [ ] Four";
	$rows = array(
		array('message_id' => 3, 'item' => 0, 'checked' => 1, 'user_id' => 0, 'guest_id' => 9, 'app_id' => 0, 'updated_at' => 100),
		array('message_id' => 3, 'item' => 1, 'checked' => 1, 'user_id' => 4, 'guest_id' => 0, 'app_id' => 0, 'updated_at' => 101),
		array('message_id' => 3, 'item' => 2, 'checked' => 1, 'user_id' => 4, 'guest_id' => 0, 'app_id' => 21, 'updated_at' => 102),
	);

	$moved = ws_checks_remap_rows($rows, $old, $new);

	pg_assert_same(2, count($moved), 'the removed item\'s tick goes');
	pg_assert_same(1, $moved[0]['item'], '"One" moved to the second line');
	pg_assert_same(9, (int) $moved[0]['guest_id'], 'the guest who ticked it stays');
	pg_assert_same(0, $moved[1]['item'], '"Three" moved to the first line');
	pg_assert_same(21, (int) $moved[1]['app_id'], 'the application that ticked it stays');
	pg_assert_same(102, (int) $moved[1]['updated_at'], 'its time stays');
}

function test_ws_checks_remap_in_writes_who_ticked()
{
	$source = ws_interact_test_source('ws_checks_remap_in');

	pg_assert_contains('guest_id', $source, 'the guest column is written back');
	pg_assert_contains('app_id', $source, 'the application column is written back');
}

// A deleted poll takes no vote and, closed, writes no result into the channel.
function test_ws_poll_deleted_message_refused()
{
	pg_assert_contains('deleted_at', ws_interact_test_source('ws_poll_vote_check'), 'a vote on a deleted poll is refused');
	pg_assert_contains('deleted_at', ws_interact_test_source('ws_poll_close'), 'a deleted poll closes without a result line');
}

// A tick is refused in an earlier version of the conversation, for the API too.
function test_ws_check_check_refuses_past()
{
	pg_assert_contains('ws_message_in_past', ws_interact_test_source('ws_check_check'), 'the earlier version is kept as it was');
}

// A poll of an earlier version of a cleared conversation is kept as it was:
// its time running out writes no result into the conversation of now.
function test_ws_polls_autoclose_skips_past()
{
	$source = ws_interact_test_source('ws_polls_autoclose');

	pg_assert_contains('ws_channel_floor', $source, 'the polls at or below the floor are left alone');
	pg_assert_contains('message_id >', $source, 'only the polls of the conversation of now close by time');
}

// One option sent twice in a change would be written twice, the later words
// over the earlier: a voted option renamed past the check, or two options
// counted where one stays.
function test_ws_poll_option_id_repeated()
{
	pg_assert_same(false, ws_poll_option_id_repeated(array(array('id' => 5, 'label' => 'A'), array('id' => 6, 'label' => 'B'), array('id' => 0, 'label' => 'C'), array('id' => 0, 'label' => 'D'))), 'new options all have id 0');
	pg_assert_same(true, ws_poll_option_id_repeated(array(array('id' => 5, 'label' => 'A'), array('id' => 6, 'label' => 'B'), array('id' => 5, 'label' => 'Z'))), 'an option sent twice');
	pg_assert_same(true, ws_poll_option_id_repeated(array(array('id' => '5', 'label' => 'A'), array('id' => 5, 'label' => 'Z'))), 'compared as numbers');
	pg_assert_same(false, ws_poll_option_id_repeated(array('A', 'B')), 'plain texts are new options');
	pg_assert_contains('ws_poll_option_id_repeated', ws_interact_test_source('ws_poll_edit_check'), 'the change refuses it');
}

// A choice of an option the asker has since left out is refused: it used to
// leave nothing chosen, which took the voter's earlier vote back.
function test_ws_poll_vote_choice()
{
	$valid = array(3, 4, 5);

	pg_assert_same(array('ok' => true, 'chosen' => array(4)), ws_poll_vote_choice(array('4'), $valid, false), 'one option');
	pg_assert_same(array('ok' => true, 'chosen' => array(4)), ws_poll_vote_choice(array(4, 5), $valid, false), 'the first of two in a single-answer poll');
	pg_assert_same(array('ok' => true, 'chosen' => array(5, 3)), ws_poll_vote_choice(array(5, 3, 5), $valid, true), 'each once, in the order chosen');
	pg_assert_same(array('ok' => true, 'chosen' => array()), ws_poll_vote_choice(array(), $valid, false), 'an empty choice takes the vote back');
	pg_assert_same(false, ws_poll_vote_choice(array(9), $valid, false)['ok'], 'an option no longer listed');
	pg_assert_same(false, ws_poll_vote_choice(array(4, 9), $valid, true)['ok'], 'one of the options no longer listed');
	pg_assert_contains('ws_poll_vote_choice', ws_interact_test_source('ws_poll_vote'), 'the vote asks it');
}

// The cap counts different emoji: one already on the message takes more
// people at the cap, a new one does not.
function test_ws_reaction_over_cap()
{
	pg_assert_same(false, ws_reaction_over_cap(19, false), 'a twentieth emoji');
	pg_assert_same(true, ws_reaction_over_cap(20, false), 'a twenty-first emoji');
	pg_assert_same(false, ws_reaction_over_cap(20, true), 'one more person on an emoji already there');
	pg_assert_contains('ws_reaction_over_cap', ws_interact_test_source('ws_reaction_check'), 'the reaction asks it');
}
