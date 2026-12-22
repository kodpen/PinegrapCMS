<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a reviewer's own work on application programmes that need no
 * database (includes/fn/application_my_reviews.php): what blind review
 * hides, the scores kept as typed and their weighted total, the days left,
 * the reminders three days and one day before a round's end, the queue's
 * Previous and Next; and the gates of my_reviews.php and its menu row.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/application_my_reviews.php');

function test_application_blind_review_hides_contact_mail_and_named_fields()
{
	$name = array('name' => 'first_name', 'type' => 'text box', 'contact_field' => 'first_name');
	$mail = array('name' => 'mail', 'type' => 'email address', 'contact_field' => '');
	$school = array('name' => 'school', 'type' => 'text box', 'contact_field' => '');
	$essay = array('name' => 'essay', 'type' => 'text area', 'contact_field' => '');

	pg_assert_true(pg_application_blind_hides($name, true, array()), 'a contact field');
	pg_assert_true(pg_application_blind_hides($mail, true, array()), 'an e-mail field');
	pg_assert_true(pg_application_blind_hides($school, true, array('school')), 'a field the programme names');
	pg_assert_false(pg_application_blind_hides($essay, true, array('school')), 'the rest shows');

	foreach (array($name, $mail, $school, $essay) as $field) {
		pg_assert_false(pg_application_blind_hides($field, false, array('school')), 'blind review off hides nothing');
	}
}

function test_application_review_scores_kept_as_typed()
{
	$criteria = array(array('id' => 'c1', 'weight' => 60), array('id' => 'c2', 'weight' => 40));

	$kept = pg_application_review_scores_input($criteria, array('c1' => '8', 'c2' => '11', 'c9' => '5'), array('c1' => '  Strong ', 'c2' => array('x')));
	pg_assert_same(array('c1' => array('score' => 8, 'note' => 'Strong'), 'c2' => array('score' => null, 'note' => '')), $kept, 'out of range and unknown dropped');
	pg_assert_same(null, pg_application_weighted_sum($criteria, pg_application_review_score_map($kept)), 'no total while one is unscored');

	$kept = pg_application_review_scores_input($criteria, array('c1' => '8', 'c2' => '10'), null);
	pg_assert_same(8.8, pg_application_weighted_sum($criteria, pg_application_review_score_map($kept)), '8 x 60 + 10 x 40 over 100');

	foreach (array('0', '1.5', ' 7', 'ten', '') as $bad) {
		$kept = pg_application_review_scores_input($criteria, array('c1' => $bad), null);
		pg_assert_same(null, $kept['c1']['score'], 'refused: ' . $bad);
	}

	// Stored and read back the same.
	$kept = pg_application_review_scores_input($criteria, array('c1' => '3'), array('c2' => 'Unclear'));
	pg_assert_same($kept, pg_application_review_scores_stored(json_encode($kept)));
	pg_assert_same(array(), pg_application_review_scores_stored(null));
}

function test_application_days_left_counts_up()
{
	$now = 1000000;

	pg_assert_same(null, pg_application_days_left(0, $now), 'no end');
	pg_assert_same(1, pg_application_days_left($now + 3600, $now), 'an hour is a day');
	pg_assert_same(3, pg_application_days_left($now + 3 * 86400, $now));
	pg_assert_same(0, pg_application_days_left($now - 1, $now), 'ended');
}

function test_application_reminders_three_days_and_one_day_each_once()
{
	$end = 2000000;
	$day = 86400;

	pg_assert_same(0, pg_application_reminder_stage($end, 0, $end - 4 * $day), 'too early');
	pg_assert_same(3, pg_application_reminder_stage($end, 0, $end - 3 * $day), 'three days before');
	pg_assert_same(0, pg_application_reminder_stage($end, $end - 3 * $day + 10, $end - 2 * $day), 'the three days\' sent');
	pg_assert_same(1, pg_application_reminder_stage($end, $end - 3 * $day + 10, $end - $day + 5), 'then the last day');
	pg_assert_same(0, pg_application_reminder_stage($end, $end - $day + 5, $end - 60), 'the last day\'s sent');
	pg_assert_same(1, pg_application_reminder_stage($end, 0, $end - 3600), 'the last day even when the three days\' was missed');
	pg_assert_same(0, pg_application_reminder_stage($end, 0, $end), 'nothing once the round has ended');
	pg_assert_same(0, pg_application_reminder_stage(0, 0, $end), 'nothing for a round without an end');
}

function test_application_queue_previous_and_next()
{
	pg_assert_same(array(0, 12), pg_application_queue_neighbours(array(11, 12, 13), 11));
	pg_assert_same(array(11, 13), pg_application_queue_neighbours(array('11', '12', '13'), 12));
	pg_assert_same(array(12, 0), pg_application_queue_neighbours(array(11, 12, 13), 13));
	pg_assert_same(array(0, 0), pg_application_queue_neighbours(array(11), 99), 'not in the queue');
}

function test_my_reviews_opens_by_membership_and_reads_only_own_reviews()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/my_reviews.php');

	// No Forms right asked; the review is looked up with the signed-in user.
	pg_assert_false(strpos($source, 'validate_forms_access') !== false, 'no Forms gate');
	pg_assert_contains("pg_application_my_review(\$mr_id, (int) \$user['id'])", $source, 'own review only');
	pg_assert_true(strpos($source, 'pg_application_my_review(') < strpos($source, "if (\$_SERVER['REQUEST_METHOD'] === 'POST') {\n    if (!\$mr_autosave)"), 'checked before any write');
	pg_assert_contains("output_error(lang('You are not a reviewer of any application programme.'), 403)", $source, 'the list refuses a non-member');

	// The ownership check is in the query itself.
	$read = pg_test_function_source('pg_application_my_review');
	pg_assert_contains('application_reviewers.user_id = ? AND application_reviewers.revoked_at = 0', $read, 'by user and not removed');
	pg_assert_contains('application_reviews.status IN (0, 1, 2)', $read, 'a conflict is not opened');

	// One fill: Send the review, drawn by the scoring screen both pages share.
	$screen = pg_test_function_source('pg_application_review_screen_html');
	pg_assert_same(1, substr_count($screen, 'pg-button-fill'), 'one fill');
	pg_assert_contains("h(lang('Send the review'))", $screen);
	pg_assert_same(0, substr_count($source, 'pg-button-fill'), 'the page draws no other');
}

function test_my_reviews_menu_row_follows_membership()
{
	$menu = pg_test_function_source('output_menu');
	pg_assert_contains("if (pg_application_review_member((int) \$user['id'])) {\n        \$menu_items[28]['id'] = 28;", $menu, 'slot 28 by membership');
	pg_assert_contains("case 'my_reviews.php':\n            \$active_menu = 28;", $menu, 'the screen lights its row');
}

// A review can be changed while it is not sent, its round is the
// programme's current one, and that round is not over (closed, its end
// passed): the outside juror's link expires then, and "My reviews" stops
// taking scores at the same time, so no late score moves the means after
// the cut.
function test_application_review_open_until_the_round_is_over()
{
	$now = 1800000000;
	$program = array('status' => 1, 'round' => 1, 'rounds' => array(array('ends_at' => $now - 60)));

	pg_assert_true(pg_application_review_open(array('status' => 1, 'round' => 1), $program, $now), 'an open programme past the round end still takes scores');
	pg_assert_false(pg_application_review_open(array('status' => 2, 'round' => 1), $program, $now), 'a sent review');
	pg_assert_false(pg_application_review_open(array('status' => 0, 'round' => 1), array('round' => 2) + $program, $now), 'a round no longer current');

	$closed = array('status' => 2) + $program;
	pg_assert_false(pg_application_review_open(array('status' => 0, 'round' => 1), $closed, $now), 'closed and the round ended');
	pg_assert_true(pg_application_review_open(array('status' => 0, 'round' => 1), array('rounds' => array(array('ends_at' => $now + 60))) + $closed, $now), 'closed, the round runs');
	pg_assert_true(pg_application_review_open(array('status' => 1, 'round' => 1), array('rounds' => array(array('ends_at' => 0))) + $closed, $now), 'closed, no round end');

	pg_assert_contains("'open'     => pg_application_review_open(\$review, \$program, time()),", pg_test_function_source('_pg_application_review_context'), 'the scoring screen and its saves read it');
}

// A post on a review that can no longer be changed says why: sent, its
// round over or no longer current, or not the reviewer's any more. The
// typed scores are not kept, so the reviewer must not read "sent".
function test_application_review_closed_message_names_the_reason()
{
	pg_assert_same(lang('This review was sent and can no longer be changed.'), pg_application_review_closed_message(array('review' => array('status' => 2))), 'sent');
	pg_assert_same(lang('The round is over: this review can no longer be changed.'), pg_application_review_closed_message(array('review' => array('status' => 1))), 'round over');
	pg_assert_same(lang('This review is not yours, or it was taken back.'), pg_application_review_closed_message(null), 'not theirs');

	$post = pg_test_function_source('pg_application_review_post');
	pg_assert_contains('$message = pg_application_review_closed_message($mr);', $post, 'one message for both answers');
	pg_assert_contains('$liveform->add_error(h($message));', $post, 'the form post says it too');
}

// Previous, Next and Enter save the review on the way: a review nothing was
// typed in stays To do instead of turning Started.
function test_application_review_untouched_stays_to_do()
{
	pg_assert_true(pg_application_review_scores_blank(array('7' => array('score' => null, 'note' => ''), '8' => array('score' => null, 'note' => ''))), 'nothing typed');
	pg_assert_false(pg_application_review_scores_blank(array('7' => array('score' => null, 'note' => ''), '8' => array('score' => 4, 'note' => ''))), 'a score');
	pg_assert_false(pg_application_review_scores_blank(array('7' => array('score' => null, 'note' => 'Strong plan'))), 'a note');
	pg_assert_true(pg_application_review_scores_blank(array()), 'no criteria');

	pg_assert_contains("if (((int) \$review['status'] === 0) && pg_application_review_scores_blank(\$scores)) {", pg_test_function_source('pg_application_review_save'), 'an untouched To do is not written');
}

// A save that wrote nothing because the review was sent meanwhile (another
// tab or device) fails instead of answering "Saved"; one whose scores were
// already stored as they are (no row changed) still succeeds.
function test_application_review_save_fails_once_the_review_was_sent()
{
	$save = pg_test_function_source('pg_application_review_save');

	pg_assert_contains("if (mysqli_affected_rows(db::\$con) < 1) {\n            return in_array((int) db_value(\"SELECT status FROM application_reviews WHERE id = '\" . (int) \$review['id'] . \"'\"), array(0, 1), true);", $save, 'nothing written: still open?');
}

// A reminder the job reaches late says the days really left.
function test_application_reminder_subject_says_the_days_really_left()
{
	pg_assert_same('Grants: the round ends in 3 days', pg_application_reminder_subject('Grants', 3), 'on time');
	pg_assert_same('Grants: the round ends in 2 days', pg_application_reminder_subject('Grants', 2), 'the three days\' reminder sent a day and a half late');
	pg_assert_same('Grants: the round ends within a day', pg_application_reminder_subject('Grants', 1), 'the last day');
}
