<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the page of a personal data request says what happened: "Nothing
 * of this person was found." only where the search ran and found nothing.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_requests.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_accounts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_request_link.php');

function _privacy_request_said_pane($kind, array $gathered)
{
	$request = array('id' => 7, 'kind' => $kind, 'status' => 'open', 'source' => 'staff', 'verified_at' => 5, 'email' => 'a@example.test', 'name' => '', 'contact_id' => 0, 'user_id' => 0, 'answer' => '');

	return pg_privacy_request_answer_pane($request, $gathered + array('status' => 'not_found', 'lists' => array()));
}

function test_privacy_request_gather_says_nothing_only_when_nothing()
{
	$none = h(lang('Nothing of this person was found.'));
	$unsure = h(lang('Nothing was found that is surely this person\'s.'));
	$left = array(
		'accounts'         => array('accounts_left' => 2),
		'the address only' => array('left' => 3),
		'places'           => array('places' => '<div>places</div>'),
		'gifts'            => array('gifts' => '<div>gifts</div>'),
	);

	foreach (array('information', 'erasure') as $kind) {
		pg_assert_contains($none, _privacy_request_said_pane($kind, array()), $kind . ': nothing at all');

		foreach ($left as $what => $gathered) {
			$pane = _privacy_request_said_pane($kind, $gathered);
			pg_assert_same(false, strpos($pane, $none), $kind . ', ' . $what . ': not "nothing"');
			pg_assert_contains($unsure, $pane, $kind . ', ' . $what);
			pg_assert_same(lang('Nothing was found that is surely this person\'s.'), pg_privacy_request_gather_line($gathered + array('status' => 'not_found', 'lists' => array())), $what . ': the folded line');
		}
	}

	pg_assert_same(lang('No record of this person'), pg_privacy_request_gather_line(array('status' => 'not_found', 'lists' => array())), 'the folded line: nothing');
}

// The letter offered says no more than the page does.
function test_privacy_request_letter_says_nothing_only_when_nothing()
{
	$left = array(
		'the address only'  => array('left' => 3),
		'an old number'     => array('old_left' => 2),
		'another name'      => array('number_named' => 1),
		'the phone number'  => array('people' => array('people' => array(), 'nameless_ids' => array(), 'kept' => null, 'number' => array('ticked' => false, 'left' => 2, 'profiles' => 0, 'named' => 0, 'kept' => null))),
		'a place not ticked' => array('places' => '<div>places</div>'),
	);

	foreach (array('information' => lang('We keep no personal data about you.'), 'erasure' => lang('You asked us to erase your personal data. We keep no personal data about you, so there was nothing to erase.')) as $kind => $none) {
		pg_assert_contains(h($none), _privacy_request_said_pane($kind, array()), $kind . ': nothing at all');

		foreach ($left as $what => $gathered) {
			$pane = _privacy_request_said_pane($kind, $gathered);
			pg_assert_same(false, strpos($pane, h($none)), $kind . ', ' . $what . ': not "nothing"');
			pg_assert_contains(h(($kind === 'erasure') ? lang('We found no record that we can tell is yours, so nothing was erased.') : lang('We found no record that we can tell is yours.')), $pane, $kind . ', ' . $what);
		}
	}

	$found = _privacy_request_said_pane('information', array('left' => 3, 'status' => 'ok', 'lists' => array('found' => array('Orders' => 2))));
	pg_assert_same(false, strpos($found, h(lang('We found no record that we can tell is yours.'))), 'records were found');
}

// A section the copy is cut at is not told as its whole number.
function test_privacy_request_cut_section_says_more_than()
{
	$lists = pg_privacy_request_gather_lists('export', array('counts' => array('orders' => 5000, 'contact' => 1), 'cut' => array('orders')));
	$text = pg_privacy_request_answer_text('information', '', 'Site', $lists);
	$more = lang(array('string' => 'more than {var:1}', 'vars' => array(pg_format_number(5000, 0))));

	pg_assert_contains('- ' . lang('Orders') . ': ' . $more, $text, 'the letter');
	pg_assert_contains('- ' . lang('Contact') . ': 1', $text, 'a whole one');
	pg_assert_contains(h($more), _privacy_request_said_pane('information', array('status' => 'ok', 'lists' => $lists)), 'and the Gather step');
	pg_assert_same(array('found' => array(lang('Contact') => 1)), pg_privacy_request_gather_lists('export', array('counts' => array('contact' => 1), 'cut' => array())), 'none cut');
}

// An erasure that waits for the address did not search.
function test_privacy_request_erasure_waiting_for_the_address()
{
	$pane = _privacy_request_said_pane('erasure', array('status' => 'address'));

	pg_assert_same(false, strpos($pane, h(lang('Nothing of this person was found.'))), 'not "nothing"');
	pg_assert_contains('privacy_erase.php', $pane, 'where it is finished');
}

function test_privacy_request_link_refusal_code()
{
	pg_assert_same('empty', pg_privacy_link_refusal(array('status' => 'not_found')), 'nothing found');
	pg_assert_same('empty', pg_privacy_link_refusal(array('status' => 'empty')), 'nobody found');
	pg_assert_same('accounts', pg_privacy_link_refusal(array('status' => 'not_found', 'accounts_left' => 1, 'left' => 2)), 'accounts left out');
	pg_assert_same('address', pg_privacy_link_refusal(array('status' => 'not_found', 'left' => 2)), 'records with the address alone');
	pg_assert_same('unticked', pg_privacy_link_refusal(array('status' => 'unticked')), 'nothing ticked');

	foreach (array('refused', 'choose', 'places', 'file') as $status) {
		pg_assert_same($status, pg_privacy_link_refusal(array('status' => $status, 'accounts_left' => 1)), $status);
	}

	// A request whose address an erasure took is not searched for.
	foreach (array('', str_repeat('0a', 32)) as $email) {
		pg_assert_same('erased', pg_privacy_link_resend(array('id' => 7, 'kind' => 'information', 'status' => 'answered', 'email' => $email), array('role' => 0, 'id' => 1)), 'no address kept');
	}

	// Each code has its sentence on the screen.
	$centre = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/privacy_centre_requests.php');
	$start = strpos($centre, "'link_new'");
	$errors = substr($centre, $start, strpos($centre, "'link_withdraw'", $start) - $start);

	foreach (array('erased', 'empty', 'accounts', 'address', 'unticked', 'refused', 'choose', 'places', 'file', 'closed', 'mail') as $code) {
		pg_assert_same(1, preg_match("/'" . $code . "' +=>/", $errors), $code . ' has a sentence');
	}
}

// Who reads the number of accounts left out reads how to go on.
function test_privacy_accounts_left_says_how_to_go_on()
{
	foreach (array(1, 4) as $count) {
		pg_assert_contains(lang('If a private person\'s account is theirs, link it to their contact and look again.'), pg_privacy_accounts_left_text($count), $count . ' left out');
	}

	pg_assert_same('', pg_privacy_accounts_left_text(0), 'none');
}

// The page behind the link tells no refusal apart.
function test_privacy_download_page_has_one_refusal()
{
	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/privacy_download.php');

	pg_assert_same(1, substr_count($page, '!pg_privacy_link_valid('), 'one check');
	pg_assert_same(1, substr_count($page, 'pg_secure_card('), 'one card');
}

// The notice after "Erase and send" does not call the person erased while
// records are left out, as the erase screen's does not.
function test_privacy_request_sent_says_what_is_left_out()
{
	pg_assert_same(lang('The answer was sent.'), pg_privacy_request_sent_text('information', 0), 'an answer');
	pg_assert_same(lang('The answer was sent and the person\'s data erased.'), pg_privacy_request_sent_text('erasure', 0), 'everything erased');
	pg_assert_same(lang('The answer was sent and the person\'s data erased, but some records are left out.'), pg_privacy_request_sent_text('erasure', 4), 'some left out');

	$former = array('ticked' => false, 'left' => 3, 'named' => 1, 'tied' => 0, 'marks' => array());
	pg_assert_same(0, pg_privacy_request_left_out(array()), 'nothing looked up');
	pg_assert_same(6, pg_privacy_request_left_out(array('old' => array('left' => 2), 'former' => $former)), 'an earlier holder\'s and a former address\'s');
	pg_assert_same(1, pg_privacy_request_left_out(array('former' => array('ticked' => true) + $former)), 'ticked, only what names somebody else');

	$centre = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/privacy_centre_requests.php');
	pg_assert_contains('pg_privacy_request_sent_text((string) $requests_request[\'kind\'], $requests_left_out)', $centre, 'the screen says it');
}
