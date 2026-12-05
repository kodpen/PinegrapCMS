<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a guest link opened in a browser that is already in a guest
 * room (includes/workspace/guests.php, ws_guest_claim_choice()): another
 * guest's link that would be taken asks before anything is spent, the
 * person's choice opens it, and the browser's own link or a link that would
 * be refused goes on in the room it holds.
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

/**
 * The session of guest A (id 11) this browser holds.
 */
function ws_guest_other_room_test_context()
{
	return array('session' => array('id' => 501, 'guest_id' => 11), 'guest' => array('id' => 11), 'channel' => array('id' => 70));
}

/**
 * A link of guest $guest_id: one-time and unspent unless told otherwise.
 */
function ws_guest_other_room_test_link($guest_id, $fields = array())
{
	return $fields + array('id' => 900 + $guest_id, 'ws_guest_id' => $guest_id, 'link_mode' => 'once', 'used_at' => 0, 'expires_at' => 0);
}

function test_ws_guest_claim_choice_claims_as_a_first_visit_with_no_session()
{
	pg_assert_same('claim', ws_guest_claim_choice(null, ws_guest_other_room_test_link(12), '', false));
	// A refused link is the claim's to refuse, with its offence, as before.
	pg_assert_same('claim', ws_guest_claim_choice(null, null, 'This link is not valid.', false));
}

function test_ws_guest_claim_choice_asks_before_another_guests_valid_link_is_spent()
{
	pg_assert_same('ask', ws_guest_claim_choice(ws_guest_other_room_test_context(), ws_guest_other_room_test_link(12), '', false));
	// A timed link of another guest asks the same.
	pg_assert_same('ask', ws_guest_claim_choice(ws_guest_other_room_test_context(), ws_guest_other_room_test_link(12, array('link_mode' => 'timed', 'expires_at' => time() + 3600)), '', false));
}

function test_ws_guest_claim_choice_switches_when_the_person_chose_the_new_link()
{
	pg_assert_same('switch', ws_guest_claim_choice(ws_guest_other_room_test_context(), ws_guest_other_room_test_link(12), '', true));
}

function test_ws_guest_claim_choice_goes_on_in_the_room_on_the_guests_own_link()
{
	// Guest A's own link, spent or not, with or without the flag.
	pg_assert_same('stay', ws_guest_claim_choice(ws_guest_other_room_test_context(), ws_guest_other_room_test_link(11, array('used_at' => 1800000000)), '', false));
	pg_assert_same('stay', ws_guest_claim_choice(ws_guest_other_room_test_context(), ws_guest_other_room_test_link(11), '', true));
}

function test_ws_guest_claim_choice_goes_on_in_the_room_on_a_link_that_would_be_refused()
{
	$context = ws_guest_other_room_test_context();

	// Guest B's one-time link already spent: nothing asked, A kept.
	pg_assert_same('stay', ws_guest_claim_choice($context, ws_guest_other_room_test_link(12, array('used_at' => 1800000000)), '', false));
	pg_assert_same('stay', ws_guest_claim_choice($context, ws_guest_other_room_test_link(12, array('used_at' => 1800000000)), '', true));
	// Ended, expired or unknown.
	pg_assert_same('stay', ws_guest_claim_choice($context, ws_guest_other_room_test_link(12), 'This conversation has ended.', true));
	pg_assert_same('stay', ws_guest_claim_choice($context, null, 'This link is not valid.', false));
}

function test_ws_guest_switch_flag_reads_only_the_page_own_value()
{
	pg_assert_same(true, ws_guest_switch_asked(array('switch' => '1')));
	pg_assert_same(true, ws_guest_switch_asked(array('switch' => 1)));
	pg_assert_same(false, ws_guest_switch_asked(array()));
	pg_assert_same(false, ws_guest_switch_asked(array('switch' => array('1'))));
	pg_assert_same(false, ws_guest_switch_asked(array('switch' => '0')));
}
