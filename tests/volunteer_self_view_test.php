<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the markup of a volunteer's own shifts
 * (includes/fn/volunteer_page_view.php) and the answers of the actions it
 * posts (pg_volunteer_self_act()): a shift's note under "My next shifts",
 * the words of a swap request's button, the answer to leaving a waitlist,
 * and an expired document's date.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_volunteering.php');

function _volunteer_self_view_test_html(array $mine, array $documents = array())
{
	$view = array(
		'programme' => array('id' => 1, 'name' => 'Food bank', 'state' => 'paused', 'roles' => array('r1' => array('name' => 'Driver')), 'call_channels' => array()),
		'volunteer' => array('id' => 4, 'state' => 'applied'),
		'mine'      => $mine,
		'open'      => array(),
		'documents' => $documents,
	);

	return pg_volunteer_page_html(array($view), array('action' => '#', 'hidden' => ''), pg_volunteer_page_site_classes());
}

function _volunteer_self_view_test_signup($state, $swap = 0, $note = '')
{
	return array(
		'id' => 9, 'shift_id' => 3, 'role' => 'r1', 'state' => $state, 'offered_at' => 0, 'swap_from' => $swap, 'asked' => false,
		'actions' => array('cancel'),
		'shift' => array('id' => 3, 'start' => '2026-12-20 09:00:00', 'end' => '2026-12-20 13:00:00', 'place' => 'Warehouse', 'note' => $note),
	);
}

// A shift's note shown under "Shifts for you" stays with it once the
// volunteer signed up.
function test_volunteer_next_shift_keeps_its_note()
{
	$html = _volunteer_self_view_test_html(array(_volunteer_self_view_test_signup('signed', 0, 'Bring <gloves>')));
	pg_assert_contains('Bring &lt;gloves&gt;', $html, 'the note, escaped');
	pg_assert_false(strpos(_volunteer_self_view_test_html(array(_volunteer_self_view_test_signup('signed'))), 'd-block small text-body-secondary"></span>') !== false, 'no empty line without a note');

	$source = pg_test_function_source('pg_volunteer_self_view');
	pg_assert_contains('volunteer_shifts.note AS shift_note', $source, 'the shift\'s note is read, not the sign-up\'s hours note');
	pg_assert_contains("'note' => (string) \$row['shift_note']", $source);
}

// A volunteer asking to take an offered place is not on the waitlist.
function test_volunteer_swap_request_is_withdrawn()
{
	$swap = _volunteer_self_view_test_html(array(_volunteer_self_view_test_signup('waiting', 7)));
	pg_assert_contains('>Withdraw my request</button>', $swap);
	pg_assert_false(strpos($swap, 'Leave the waitlist') !== false, 'no waitlist words for a swap request');
	pg_assert_contains('>Leave the waitlist</button>', _volunteer_self_view_test_html(array(_volunteer_self_view_test_signup('waiting'))));

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_contains("if (r.__volunteering_state === 'swap') buttons = button(danger, _sdT('Withdraw my request'));", $js, 'the designer\'s twin says the same');
}

// Leaving the waitlist gives up no place: the answer does not say a place
// was cancelled.
function test_volunteer_waitlist_left_answer()
{
	$text = pg_volunteer_answer_text('waitlist_left');
	pg_assert_same(array(lang('You are no longer waiting for this shift.'), true), $text);
	pg_assert_same(array(lang('Your place was cancelled.'), true), pg_volunteer_answer_text('cancelled'), 'a signed place given back keeps its words');

	$source = pg_test_function_source('pg_volunteer_self_act');
	pg_assert_contains("\$answer = 'waitlist_left';", $source, 'a waiting row given up answers waitlist_left');
}

// An expired document says so instead of "Valid until" a past day.
function test_volunteer_document_date_words()
{
	$date = function ($day) {
		return get_absolute_time(array('timestamp' => strtotime($day), 'type' => 'date', 'format' => 'plain_text'));
	};

	pg_assert_same(array(lang(array('string' => 'Expired on {var:1}', 'vars' => array($date('2026-12-09')))), true), pg_volunteer_document_date_text('2026-12-09', '2026-12-10'));
	pg_assert_same(array(lang(array('string' => 'Valid until {var:1}', 'vars' => array($date('2026-12-10')))), false), pg_volunteer_document_date_text('2026-12-10', '2026-12-10'), 'valid on its last day');
	pg_assert_same(array(lang('No end date'), false), pg_volunteer_document_date_text(null, '2026-12-10'));

	$html = _volunteer_self_view_test_html(array(), array(array('kind' => 'First aid', 'valid_until' => '2020-01-31', 'file_name' => '')));
	pg_assert_contains('<span class="small text-danger">' . h(pg_volunteer_document_date_text('2020-01-31', date('Y-m-d'))[0]) . '</span>', $html, 'an expired date in the danger colour');
}
