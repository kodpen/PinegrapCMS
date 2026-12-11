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
