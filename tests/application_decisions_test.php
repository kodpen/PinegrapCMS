<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an application programme's decisions that need no database
 * (includes/fn/application_decisions.php): the decision codes, which change
 * is allowed, the next on the waitlist, the decision e-mails' counts and
 * when the submitter sees the result.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/application_decisions.php');

function test_application_decisions_codes_and_keys()
{
	pg_assert_same(1, pg_application_decision_code('accepted'));
	pg_assert_same(2, pg_application_decision_code('rejected'));
	pg_assert_same(3, pg_application_decision_code('waitlisted'));
	pg_assert_same(4, pg_application_decision_code('declined'));
	pg_assert_same(0, pg_application_decision_code('none'));
	pg_assert_same(0, pg_application_decision_code(array('accepted')));
	pg_assert_same('accepted', pg_application_decision_key(1));
	pg_assert_same('declined', pg_application_decision_key('4'));
	pg_assert_same('', pg_application_decision_key(0));
	pg_assert_same('', pg_application_decision_key(9));
}

function test_application_decisions_allowed_changes()
{
	// Any of the three, or back to none; never the same again.
	pg_assert_true(pg_application_decision_allowed(0, 1));
	pg_assert_true(pg_application_decision_allowed(3, 2));
	pg_assert_true(pg_application_decision_allowed(1, 0));
	pg_assert_false(pg_application_decision_allowed(2, 2));
	pg_assert_false(pg_application_decision_allowed(0, 0));
	pg_assert_false(pg_application_decision_allowed(1, 7));

	// Declined only follows an acceptance.
	pg_assert_true(pg_application_decision_allowed(1, 4));
	pg_assert_false(pg_application_decision_allowed(0, 4));
	pg_assert_false(pg_application_decision_allowed(3, 4));

	// A declined place is not handed back by a change of decision.
	pg_assert_false(pg_application_decision_allowed(4, 1));
	pg_assert_false(pg_application_decision_allowed(4, 0));
}

function test_application_decisions_waitlist_next_in_the_category_by_score()
{
	$entries = array(
		10 => array('category' => 'Art', 'decision' => 3, 'round' => 1, 'score_raw' => 700, 'score_adjusted' => 650),
		11 => array('category' => 'Art', 'decision' => 3, 'round' => 1, 'score_raw' => 650, 'score_adjusted' => 720),
		12 => array('category' => 'Music', 'decision' => 3, 'round' => 1, 'score_raw' => 990, 'score_adjusted' => 990),
		13 => array('category' => 'Art', 'decision' => 2, 'round' => 1, 'score_raw' => 999, 'score_adjusted' => 999),
		14 => array('category' => 'Art', 'decision' => 4, 'round' => 1, 'score_raw' => 999, 'score_adjusted' => 999),
	);

	pg_assert_same(10, pg_application_waitlist_next($entries, 'Art', 'raw'));
	pg_assert_same(11, pg_application_waitlist_next($entries, 'Art', 'corrected'));
	pg_assert_same(12, pg_application_waitlist_next($entries, 'Music', 'raw'));
	pg_assert_same(0, pg_application_waitlist_next($entries, 'Dance', 'raw'));
	pg_assert_same(0, pg_application_waitlist_next(array(), '', 'raw'));
}

function test_application_decisions_waitlist_next_prefers_the_later_round_then_the_first_entry()
{
	$entries = array(
		20 => array('category' => '', 'decision' => 3, 'round' => 1, 'score_raw' => 900, 'score_adjusted' => 0),
		21 => array('category' => '', 'decision' => 3, 'round' => 2, 'score_raw' => 500, 'score_adjusted' => 0),
		22 => array('category' => '', 'decision' => 3, 'round' => 2, 'score_raw' => 500, 'score_adjusted' => 0),
	);

	// A later round got further; a tie goes to the earlier entry.
	pg_assert_same(21, pg_application_waitlist_next($entries, '', 'raw'));
	unset($entries[21]);
	pg_assert_same(22, pg_application_waitlist_next($entries, '', 'raw'));
}

function test_application_decisions_mail_counts()
{
	$texts = array(
		'accepted' => array('subject' => 'Welcome', 'body' => 'You are in, ^^name^^.'),
		'rejected' => array('subject' => 'Thank you', 'body' => ''),
	);
	$rows = array(
		array('decision' => 1, 'mailed_at' => 0, 'email' => 'a@example.com'),
		array('decision' => 1, 'mailed_at' => 0, 'email' => ''),
		array('decision' => 1, 'mailed_at' => 1700000000, 'email' => 'b@example.com'),
		array('decision' => 2, 'mailed_at' => 0, 'email' => 'c@example.com'),
		array('decision' => 3, 'mailed_at' => 0, 'email' => 'd@example.com'),
		array('decision' => 4, 'mailed_at' => 0, 'email' => 'e@example.com'),
		array('decision' => 0, 'mailed_at' => 0, 'email' => 'f@example.com'),
	);

	pg_assert_same(array(
		'accepted' => array('send' => 1, 'no_address' => 1, 'written' => true),
		'rejected' => array('send' => 1, 'no_address' => 0, 'written' => false),
		'waitlisted' => array('send' => 1, 'no_address' => 0, 'written' => false),
	), pg_application_mail_counts($rows, $texts));
	pg_assert_same(1, pg_application_mail_sendable(pg_application_mail_counts($rows, $texts)));
}

function test_application_decisions_result_shows_only_once_mailed()
{
	pg_assert_false(pg_application_result_visible(1, 0));
	pg_assert_true(pg_application_result_visible(1, 1700000000));
	pg_assert_true(pg_application_result_visible('3', '1700000000'));
	pg_assert_true(pg_application_result_visible(4, 1700000000));
	pg_assert_false(pg_application_result_visible(0, 1700000000));
}

function test_application_decisions_posted_ids_keep_only_the_programme_s()
{
	pg_assert_same(array(3, 5), pg_application_posted_ids(array('3', '5', '5', 'x', '9', array(1)), array(3 => true, 5 => true, 7 => true)));
	pg_assert_same(array(), pg_application_posted_ids('3', array(3 => true)));
}

function test_application_decisions_tab_markup_follows_the_description()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_application_program.php');
	$start = strpos($source, '// The Decisions tab');
	$tab = substr($source, $start, strpos($source, 'echo pg_page_shell(') - $start);

	// The bulk buttons for the ticked rows, a decision select a row, and
	// "Send the decision e-mails" as the view's one fill outside the drawer.
	pg_assert_contains('name="submit_bulk" value="accepted"', $tab);
	pg_assert_contains('name="submit_bulk" value="rejected"', $tab);
	pg_assert_contains('name="submit_bulk" value="waitlisted"', $tab);
	pg_assert_contains('name="decision[\' . $ap_eid . \']"', $tab);
	pg_assert_contains('data-pg-ap-open="aprog_send"', $tab);

	// The drawer: counts, a preview per text, Send as its one fill.
	pg_assert_contains("1. ' . h(lang('Who gets which e-mail'))", $tab);
	pg_assert_contains("2. ' . h(lang('Preview'))", $tab);
	pg_assert_contains("3. ' . h(lang('Send'))", $tab);
	pg_assert_same(2, substr_count($tab, 'pg-button-fill'), 'one fill on the screen, one in the drawer');
	pg_assert_false(strpos($tab, 'btn btn-') !== false, 'look A buttons only');
	pg_assert_contains("\$ap_tab('decisions', lang('Decisions'))", $source, 'the Decisions tab');
}

// Two "Call the next" presses on one declined row ran side by side, both
// passed the waitlist_call check and each accepted a waitlisted entry: the
// call holds the declined entry's lock and checks and picks inside it.
function test_application_decisions_waitlist_call_runs_under_the_declined_entry_s_lock()
{
	$name = pg_application_waitlist_lock_name(12);

	pg_assert_contains('_12', $name, 'the lock names the declined entry');
	pg_assert_true($name !== pg_application_waitlist_lock_name(13), 'each declined entry has its own lock');
	pg_assert_true(strlen($name) <= 64, 'GET_LOCK takes at most 64 characters');

	$module = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/application_decisions.php');
	$call = substr($module, strpos($module, 'function pg_application_waitlist_call('));
	$call = substr($call, 0, strpos($call, "\n}\n"));
	pg_assert_contains('GET_LOCK', $call);
	pg_assert_contains('RELEASE_LOCK', $call);
	pg_assert_true(strpos($call, 'GET_LOCK') < strpos($call, 'pg_application_waitlist_call_locked('), 'the call runs inside the lock');
	pg_assert_false(strpos($call, 'pg_application_waitlist_called(') !== false, 'the call is not checked before the lock');
	pg_assert_false(strpos($call, 'pg_application_waitlist_take(') !== false, 'the next is not picked before the lock');

	$locked = substr($module, strpos($module, 'function pg_application_waitlist_call_locked('));
	$locked = substr($locked, 0, strpos($locked, "\n}\n"));
	pg_assert_contains('pg_application_waitlist_called(', $locked, 'the call is checked inside the lock');
	pg_assert_true(strpos($locked, 'pg_application_waitlist_called(') < strpos($locked, 'pg_application_waitlist_take('), 'checked before the next is picked');
}

function test_application_decision_save_changes_only_what_the_screen_changed()
{
	pg_assert_true(function_exists('pg_application_decision_changes'), 'the row save compares with what the screen showed');

	if (!function_exists('pg_application_decision_changes')) {
		return;
	}

	// Entry 1: accepted by another manager after this screen showed none.
	// Entry 2: changed on this screen from none to rejected.
	// Entry 3: left as shown. Entry 4: not listed.
	$listed = array(1 => array('decision' => 1), 2 => array('decision' => 0), 3 => array('decision' => 3));
	$posted = array(1 => 'none', 2 => 'rejected', 3 => 'waitlisted', 4 => 'accepted');
	$shown = array(1 => '0', 2 => '0', 3 => '3', 4 => '0');

	pg_assert_same(array(2 => array(2)), pg_application_decision_changes($posted, $shown, $listed), 'a decision made meanwhile is not overwritten');
	pg_assert_same(array(0 => array(1)), pg_application_decision_changes(array(1 => 'none'), array(1 => '1'), $listed), 'a change from what was shown is kept');
	pg_assert_same(array(), pg_application_decision_changes(array(2 => 'accepted'), array(), $listed), 'a row without its shown decision changes nothing');
	pg_assert_same(array(), pg_application_decision_changes(array(2 => 'bogus'), array(2 => '0'), $listed), 'an unknown word changes nothing');
	pg_assert_same(array(), pg_application_decision_changes('x', null, $listed));

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_application_program.php');
	pg_assert_contains('pg_application_decision_changes($ap_chosen, $ap_shown, $ap_listed)', $screen, 'the screen saves through it');
	pg_assert_contains('name="shown[\' . $ap_eid . \']"', $screen, 'each row posts the decision it showed');
}

// A decision e-mail that could not be sent keeps its entry waiting: it is
// neither counted as sent nor recorded as mailed, and an applicant whose
// e-mail never left is not shown a result. The send stops at a mail server
// that does not take mail, so a press does not wait on it once per entry.
function test_application_decisions_mail_not_sent_still_waits()
{
	$run = function (array $answers) {
		$log = array();
		$outcome = pg_application_mail_send_rows(
			array(array('id' => 1), array('id' => 2), array('id' => 3)),
			function ($row) use (&$log) { $log[] = 'claim ' . $row['id']; return true; },
			function ($row) use ($answers) { return $answers[$row['id']]; },
			function ($row) use (&$log) { $log[] = 'release ' . $row['id']; },
			function ($row) use (&$log) { $log[] = 'record ' . $row['id']; });

		return array($outcome, $log);
	};
	$ok = array('sent' => true, 'error' => '', 'permanent' => false);
	$down = array('sent' => false, 'error' => 'SMTP connect() failed.', 'permanent' => false);
	$refused = array('sent' => false, 'error' => 'Invalid address', 'permanent' => true);

	list($outcome, $log) = $run(array(1 => $ok, 2 => $ok, 3 => $ok));
	pg_assert_same(array('sent' => 3, 'failed' => 0, 'error' => ''), $outcome);
	pg_assert_same(array('claim 1', 'record 1', 'claim 2', 'record 2', 'claim 3', 'record 3'), $log);

	list($outcome, $log) = $run(array(1 => $ok, 2 => $down, 3 => $ok));
	pg_assert_same(array('sent' => 1, 'failed' => 1, 'error' => 'SMTP connect() failed.'), $outcome);
	pg_assert_same(array('claim 1', 'record 1', 'claim 2', 'release 2'), $log, 'the server is asked no more, the third is untouched');

	list($outcome, $log) = $run(array(1 => $refused, 2 => $ok, 3 => $ok));
	pg_assert_same(array('sent' => 2, 'failed' => 1, 'error' => 'Invalid address'), $outcome, 'one bad address stops nobody else');
	pg_assert_same(array('claim 1', 'release 1', 'claim 2', 'record 2', 'claim 3', 'record 3'), $log);

	// A press at the same moment holds the entry: neither sent nor failed.
	$taken = pg_application_mail_send_rows(array(array('id' => 1)), function () { return false; }, function () { throw new Exception('mailed'); }, function () {}, function () {});
	pg_assert_same(array('sent' => 0, 'failed' => 0, 'error' => ''), $taken);

	$screen = pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_application_program.php');
	pg_assert_contains("if (\$ap_sent['failed'] > 0) {", $screen, 'the screen says what did not go');
}

// Two entries declined at the same moment read the same waiting list: the
// one that comes second takes the next instead of calling nobody.
function test_application_decisions_waitlist_take_passes_one_taken_meanwhile()
{
	$entry = function ($score, $category = '') {
		return array('category' => $category, 'decision' => 3, 'round' => 1, 'score_raw' => $score, 'score_adjusted' => $score);
	};
	$entries = array(31 => $entry(900), 32 => $entry(800), 33 => $entry(700), 34 => $entry(950, 'Music'));
	$asked = array();
	$claim = function (array $free) use (&$asked) {
		return function ($id) use ($free, &$asked) { $asked[] = $id; return in_array($id, $free, true); };
	};

	pg_assert_same(31, pg_application_waitlist_take($entries, '', 'raw', $claim(array(31, 32, 33))));
	pg_assert_same(array(31), $asked, 'one place calls one');

	$asked = array();
	pg_assert_same(32, pg_application_waitlist_take($entries, '', 'raw', $claim(array(32, 33, 34))));
	pg_assert_same(array(31, 32), $asked, 'the next one in the same category');

	$asked = array();
	pg_assert_same(0, pg_application_waitlist_take($entries, '', 'raw', $claim(array())));
	pg_assert_same(array(31, 32, 33), $asked, 'each is asked once');
	pg_assert_same(0, pg_application_waitlist_take(array(), '', 'raw', $claim(array(31))));
}

// "Declined" alone is translated as a refusal by the organiser ("Reddedildi",
// "Abgelehnt"), so a place its owner gave up is named with its own words.
function test_application_decisions_a_place_given_up_is_not_called_refused()
{
	$screen = pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_application_program.php');

	pg_assert_false(strpos($screen, "lang('Declined')") !== false, 'the state on the Decisions tab is not the refusal word');
	pg_assert_contains("lang('Place declined')", $screen);
}

function test_application_decisions_name_the_emails_with_an_empty_place()
{
	$texts = array(
		'accepted' => array('subject' => 'Welcome', 'body' => 'Your number: ^^Register_No^^. [[Room ^^room^^||No room]] ^^reference_code^^'),
		'rejected' => array('subject' => 'About ^^first^^', 'body' => 'Reason: ^^reason^^'),
	);
	$fields = array('register_no' => 'register_no', 'room' => 'room', 'first' => 'first', 'reason' => 'reason');
	$sendable = array(
		array('form_id' => 1, 'decision' => 1),
		array('form_id' => 2, 'decision' => 1),
		array('form_id' => 3, 'decision' => 2),
	);
	$filled = array(1 => array('register_no' => true), 3 => array('first' => true));

	pg_assert_same(array('register_no', 'reference_code'), pg_application_mail_printed_fields($texts['accepted']['body']));
	// A place with its own words for an empty field, and a value that is no
	// field of the form, are not named.
	pg_assert_same(array(2 => array('register_no'), 3 => array('reason')), pg_application_mail_gaps($sendable, $texts, $fields, $filled));
	pg_assert_same(array(), pg_application_mail_gaps(array($sendable[0]), $texts, $fields, $filled));

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_application_program.php');
	pg_assert_same(1, substr_count($screen, 'pg_application_mail_gaps_html('));
}
