<?php
/**
 * Pinegrap - tests/guest_becomes_member_test.php
 *
 * A guest who later opens an account with the same e-mail address: the
 * mailing lists joined as a guest stay as they are when the member saves the
 * E-mail Preferences page without having been shown them.
 */

require_once PG_FUNCTIONS_DIR . '/includes/fn/email_preference_lists.php';

function test_guest_member_lists_shown_over_every_contact()
{
	// Contact 3 is the account's own, 2 the guest's: the guest is on 35, has
	// left 8, and the member has a refusal of their own on 35.
	$members = array(
		array('contact_id' => '2', 'contact_group_id' => '35'),
		array('contact_id' => '2', 'contact_group_id' => '8'),
		array('contact_id' => '3', 'contact_group_id' => '1'),
	);
	$answers = array(
		array('contact_id' => '2', 'contact_group_id' => '8', 'opt_in' => '0'),
		array('contact_id' => '3', 'contact_group_id' => '35', 'opt_in' => '0'),
	);

	pg_assert_same(array(35 => true, 8 => false, 1 => true), pg_email_lists_state($members, $answers),
		'a list is on while one of the contacts takes its mail');
	pg_assert_same(array(), pg_email_lists_state(false, false), 'a failed read shows no list');
}

function test_guest_member_unseen_list_is_left_alone()
{
	// The page showed the box unticked and it came back unticked.
	pg_assert_same(false, pg_email_list_answer_for(false, false, false), 'another contact keeps the list it is on');
	pg_assert_same(true, pg_email_list_answer_for(true, false, false), 'the own contact keeps the refusal, as before');
	// Shown ticked through the guest's contact, left ticked.
	pg_assert_same(false, pg_email_list_answer_for(false, true, true), 'nothing changed');
	pg_assert_same(false, pg_email_list_answer_for(true, true, true), 'the own contact does not join beside the guest one');
	// A changed answer is the person's, for the whole address.
	pg_assert_same(true, pg_email_list_answer_for(false, true, false), 'an unticked list is left with every contact');
	pg_assert_same(true, pg_email_list_answer_for(false, false, true), 'a ticked list is joined');
}

function test_guest_member_same_reading_on_every_screen()
{
	foreach (array('email_preferences.php', 'get_email_preferences.php', 'includes/fn/widgets_account.php') as $path) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path);

		pg_assert_contains('pg_email_lists_shown(', $source, $path . ' reads the lists as the others do');
	}

	pg_assert_contains('pg_email_list_answer_for(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/email_preferences.php'),
		'the save writes what was answered');
}
