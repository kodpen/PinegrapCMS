<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults a bug hunt of Contacts › Privacy centre found: the
 * erasure answer that counted the request being answered as kept data, the
 * answer or reason lost on a failed send, the message hidden under the
 * request's drawer, the filter segment of the ending requests and the
 * empty "Handled by" of a closed request.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_requests.php');

// The request being answered is anonymised by its own erasure: it is not a
// record "the law keeps" of a person the site knows nothing else about.
function test_privacy_hunt_erase_lists_leave_out_the_request_answered()
{
	$labels = pg_privacy_erase_labels();
	$only = pg_privacy_request_gather_lists('erase', array('tables' => array(
		'privacy_requests' => array('action' => 'anonymise', 'rows' => 1),
	)), 1);

	pg_assert_same(array(), $only['kept'], 'the request itself is no kept record');
	pg_assert_same(lang('No record of this person'), pg_privacy_request_gather_line(array('status' => 'ok', 'lists' => $only)), 'the gather line says nothing was found');
	pg_assert_contains('there was nothing to erase', pg_privacy_request_answer_text('erasure', '', 'Shop', $only), 'the answer does not say data was erased');

	$older = pg_privacy_request_gather_lists('erase', array('tables' => array(
		'privacy_requests' => array('action' => 'anonymise', 'rows' => 3),
	)), 1);

	pg_assert_same(array($labels['privacy_requests'] => 2), $older['kept'], 'the person\'s earlier requests are still listed');
}

// A send that failed (no mail, a hold) brings the drawer back with the text
// staff wrote, not the kind's template again.
function test_privacy_hunt_answer_pane_keeps_the_draft()
{
	$request = array('id' => 7, 'kind' => 'correction', 'status' => 'open', 'source' => 'staff', 'verified_at' => 5, 'email' => 'a@example.test', 'name' => '', 'contact_id' => 0, 'user_id' => 0, 'answer' => '');
	$gathered = array('status' => 'ok', 'lists' => array('found' => array()));

	pg_assert_contains('My own &lt;words&gt;</textarea>', pg_privacy_request_answer_pane($request, $gathered, 'My own <words>'), 'the draft, escaped, fills the answer');
}

// What a failed send or refusal keeps for the drawer: the request, the
// answer and the reason; nothing for another action or a request not named.
function test_privacy_hunt_draft_kept_on_a_failed_send()
{
	pg_assert_same(array('id' => 7, 'answer' => 'A', 'reason' => 'R'), pg_privacy_request_draft(7, array('answer' => 'A', 'reason' => 'R')), 'both texts');
	pg_assert_same(array('id' => 7, 'answer' => '', 'reason' => ''), pg_privacy_request_draft(7, array('answer' => array('x'))), 'a non-string is no text');
	pg_assert_same(null, pg_privacy_request_draft(0, array('answer' => 'A')), 'no request');
}

// The screen's message stands inside the drawer that opens with the
// screen: under its backdrop nobody read why the drawer came back.
function test_privacy_hunt_drawer_shows_the_message()
{
	$html = _pg_privacy_request_drawer_frame('privacy_request', 'T', '', '', '<p>body</p>', '', true, '<div class="alert">The e-mail could not be sent.</div>');

	pg_assert_contains('<div class="drawer-body flex-grow-1 overflow-auto"><div class="alert">The e-mail could not be sent.</div><p>body</p>', $html, 'the message leads the drawer body');
}
