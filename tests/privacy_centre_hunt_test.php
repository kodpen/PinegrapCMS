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

if (!defined('HOSTNAME_SETTING')) {
	define('HOSTNAME_SETTING', 'example.test');
}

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

// "N requests end within 7 days" opens the ending requests, a part of the
// open ones: the Open segment stays the current one.
function test_privacy_hunt_ending_filter_marks_open()
{
	$html = pg_privacy_request_filters('ending');

	pg_assert_contains('class="pg-seg-item is-active" href="privacy_centre.php?view=requests&amp;filter=open" aria-current="true"', $html, 'Open is current');
	pg_assert_same(1, substr_count($html, 'is-active'), 'one segment current');
	pg_assert_contains('filter=answered" aria-current="true"', pg_privacy_request_filters('answered'), 'another filter its own');
}

// A closed request names who handled it, or a dash: never an empty value.
function test_privacy_hunt_closed_request_handler()
{
	pg_assert_same('ayse', pg_privacy_request_handler_text('ayse'), 'the name');
	pg_assert_same('–', pg_privacy_request_handler_text(''), 'nobody was assigned');
	pg_assert_same('–', pg_privacy_request_handler_text(null), 'the account is gone');
}

// A save the bounds refused comes back with what was typed: the period the
// error names, the switch, a form's own period and the interval.
function test_privacy_hunt_rules_card_keeps_what_was_typed()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_centre.php');

	$card = array(
		'rules'      => pg_privacy_rules_normalise(array('contacts' => array('on' => false, 'period' => 3))),
		'state'      => array(),
		'labels'     => pg_privacy_rules_labels(),
		'forms'      => array(array('id' => 12, 'name' => 'Contact', 'submissions' => 4)),
		'may_change' => true,
		'dry'        => null,
		'entries'    => array(),
		'typed'      => array('contacts' => array('period' => '99', 'on' => '1'), 'forms' => array('pages' => array(12 => '5'))),
	);
	$card['typed']['interval'] = '7';
	$html = pg_privacy_centre_rules_card($card);

	pg_assert_contains('name="rules[contacts][period]" id="privacy_rule_contacts_period" value="99"', $html, 'the period typed');
	pg_assert_contains('id="privacy_rule_contacts_on" aria-describedby="privacy_rule_contacts_line" checked', $html, 'the switch as it was flipped');
	pg_assert_false(strpos($html, 'id="privacy_rule_forms_on" aria-describedby="privacy_rule_forms_line" checked') !== false, 'a switch left off stays off');
	pg_assert_contains('id="privacy_rule_form_12" value="5"', $html, 'a form\'s own period');
	pg_assert_contains('id="privacy_rules_interval" value="7"', $html, 'the interval');
}

// The bounds a refused period names are on screen only in the error: the
// row keeps them for a screen reader alone.
function test_privacy_hunt_rule_error_names_the_bounds()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_centre.php');

	$labels = pg_privacy_rules_labels();
	$spec = pg_privacy_rules_catalogue()['contacts'];
	$text = pg_privacy_centre_rule_error('contacts', 'period', $labels);

	pg_assert_contains($labels['rules']['contacts'] . ': ', $text, 'the rule');
	pg_assert_contains(lang(array('string' => '{var:1} to {var:2}', 'vars' => array($spec['min'], $spec['max']))) . ' ' . lang('years'), $text, 'its bounds');
	pg_assert_contains(lang(array('string' => '{var:1} to {var:2}', 'vars' => array(0, pg_privacy_rules_catalogue()['forms']['max']))), pg_privacy_centre_rule_error('forms', 'pages', $labels), 'a form\'s own period from 0');
	pg_assert_same($labels['errors']['interval'], pg_privacy_centre_rule_error('interval', 'interval', $labels), 'the interval names its own');
}
