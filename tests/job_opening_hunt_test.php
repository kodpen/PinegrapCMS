<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults found on the path of a job opening, from the notice
 * to the hire (docs/memory/core/job-opening-hunt.md).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_retention.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/application_decisions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');

// The "Form submissions" rule deletes an applicant's submission: the entry
// with its scores and decision, and the reviewers' notes on it, go as well.
function test_job_opening_retention_takes_the_entry_and_its_reviews()
{
	$entries = pg_privacy_rule_entries('forms');

	pg_assert_true(in_array('application_reviews', $entries, true), 'the reviews');
	pg_assert_true(in_array('application_entries', $entries, true), 'the entry');
	pg_assert_false(in_array('application_reviewers', $entries, true), 'a juror is not the applicant');

	$scope = _pg_privacy_rule_scope(array('form_ids' => array(5), 'application_entry_ids' => array(9)));
	pg_assert_same(array(9), $scope['application_entry_ids'] ?? null, 'the scope carries the entries');
	pg_assert_same(array(), _pg_privacy_rule_scope(array())['application_entry_ids'] ?? null, 'none for another rule');

	pg_assert_contains("'application_entry_ids' =>", pg_test_function_source('pg_privacy_rule_one'), 'the rule finds them');
}

// A submission deleted by the rule, or by erasing the applicant, takes what
// names it, as deleting it on its screen does: the colleagues' comments on
// it with their attachments, its bell rows, its view rows and its votes.
function test_job_opening_erased_submission_takes_its_comments_and_bell_rows()
{
	pg_assert_true(function_exists('_pg_privacy_erase_apply_forms'), 'the erasure has its own step for submissions');

	if (!function_exists('_pg_privacy_erase_apply_forms')) {
		return;
	}

	$step = pg_test_function_source('_pg_privacy_erase_apply_forms');
	$delete = pg_test_function_source('pg_submitted_form_delete');

	foreach (array('pg_notification_delete_for_record(\'form_id\'', 'pg_sfv_delete_views(\'submitted_form_id\'', 'pg_comment_delete_record_thread(', 'pg_kb_vote_delete_records(') as $call) {
		pg_assert_contains($call, $delete, $call . ' on the screen');
		pg_assert_contains($call, $step, $call . ' in the erasure');
	}

	pg_assert_true(strpos($step, '_pg_privacy_erase_write(\'forms\'') > strpos($step, 'pg_comment_delete_record_thread('), 'the submission goes last');
}

// Accept, Reject and Waitlist on the ticked rows of a screen opened before
// a colleague decided: the colleague's decision stays, and the screen says
// how many rows it left.
function test_job_opening_ticked_rows_keep_a_colleague_s_decision()
{
	pg_assert_true(function_exists('pg_application_bulk_choice'), 'the ticked rows become choices');

	if (!function_exists('pg_application_bulk_choice')) {
		return;
	}

	// 1: accepted meanwhile. 2 and 3: as shown. 4: not in the programme.
	$listed = array(1 => array('decision' => 1), 2 => array('decision' => 0), 3 => array('decision' => 3));
	$shown = array(1 => '0', 2 => '0', 3 => '3', 4 => '0');
	$choice = pg_application_bulk_choice('rejected', array('1', '2', '3', '4', 'x'), $listed);

	pg_assert_same(array(1 => 'rejected', 2 => 'rejected', 3 => 'rejected'), $choice);
	pg_assert_same(array(2 => array(2, 3)), pg_application_decision_changes($choice, $shown, $listed), 'the acceptance stays');
	pg_assert_same(1, pg_application_decision_overtaken($choice, $shown, $listed), 'one row was left');
	pg_assert_same(0, pg_application_decision_overtaken(array(1 => 'accepted', 2 => 'none'), $shown, $listed), 'the same decision, and a row not changed here, are no surprise');
	pg_assert_same(array(), pg_application_bulk_choice(array('rejected'), array('1'), $listed), 'no word');

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_application_program.php');
	pg_assert_contains('pg_application_bulk_choice($_POST[\'submit_bulk\']', $screen);
	pg_assert_contains('pg_application_decision_overtaken(', $screen);
}

// Send mails what the drawer counted and previewed. A decision recorded
// while the drawer stood open waits for the next look at it.
function test_job_opening_send_mails_only_what_the_drawer_showed()
{
	pg_assert_true(function_exists('pg_application_mail_shown_rows'), 'the send compares with the drawer');

	if (!function_exists('pg_application_mail_shown_rows')) {
		return;
	}

	$texts = array('accepted' => array('subject' => 'S', 'body' => 'B'), 'rejected' => array('subject' => 'S', 'body' => 'B'));
	$row = function ($id, $decision, $email = 'a@example.com') {
		return array('id' => $id, 'form_id' => $id + 100, 'decision' => $decision, 'mailed_at' => 0, 'email' => $email);
	};
	$drawn = pg_application_mail_sendable_rows(array($row(1, 1), $row(2, 2), $row(3, 2, ''), $row(4, 3)), $texts);

	pg_assert_same(array(1, 2), array_column($drawn, 'id'), 'an address and a written text');
	pg_assert_same('1:1,2:2', pg_application_mail_shown($drawn));

	// Meanwhile 1 was changed to rejected and 5 was rejected.
	$now = array($row(1, 2), $row(2, 2), $row(5, 2));
	pg_assert_same(array(2), array_column(pg_application_mail_shown_rows($now, '1:1,2:2'), 'id'), 'neither the changed one nor the new one');
	pg_assert_same(array(), pg_application_mail_shown_rows($now, null), 'nothing without the drawer');
	pg_assert_same(array(), pg_application_mail_shown_rows($now, array('1:2')), 'a list is not the drawer\'s field');

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_application_program.php');
	pg_assert_contains('name="mail_shown"', $screen, 'the drawer posts what it drew');
	pg_assert_contains('pg_application_mail_send($ap_program, $_POST[\'mail_shown\'] ?? null)', $screen);
}

// A CV replaced through the correction link: the first one goes once its
// answer names the new one, or no export would name it and no erasure reach
// it. A file something else names, the record's History too, stays.
function test_job_opening_corrected_upload_takes_the_replaced_file()
{
	pg_assert_true(function_exists('pg_submitted_form_forget_replaced'), 'the replaced files are cleared');

	if (!function_exists('pg_submitted_form_forget_replaced')) {
		return;
	}

	$forget = pg_test_function_source('pg_submitted_form_forget_replaced');
	pg_assert_contains('$files = $file_ids ? pg_record_revision_files_unnamed($file_ids) : array();', $forget, 'only what nothing names any more');

	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/application_fix.php');
	$read = strpos($page, '$af_replaced = pg_submitted_form_upload_ids(');
	$save = strpos($page, 'pg_application_fix_save(');
	$clear = strpos($page, 'pg_submitted_form_forget_replaced($af_replaced, ');

	pg_assert_true(($read !== false) && ($clear !== false), 'the page reads them and clears them');
	pg_assert_true(($read < $save) && ($save < $clear), 'read before the save, cleared after it');
	// One upload may be saved before another is refused.
	pg_assert_true($clear < strpos($page, "if (\$af_saved['ok'])"), 'also after a save that stopped half way');
}

// A CV over post_max_size sent through the correction link: PHP drops the
// whole body, the link's token with it, and the page called a good link
// invalid.
function test_job_opening_correction_link_survives_a_body_over_the_limit()
{
	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/application_fix.php');

	pg_assert_contains("action=\"' . h(pg_tr_script_url(\$af_page . '?t=' . \$af_token)) . '\"", $page, 'the token is in the address too');
	pg_assert_contains('$af_discarded = pg_post_body_discarded();', $page);
	pg_assert_contains('$af_input = ($af_post && !$af_discarded) ? $_POST : $_GET;', $page, 'then the link is read from it');
	pg_assert_contains('pg_upload_body_discarded_message(', $page, 'and the reason is said');
	pg_assert_true(strpos($page, 'if ($af_discarded)') < strpos($page, 'validate_token_field()'), 'before the token check, which the lost body cannot pass');
}

// A Set-up page left open while a colleague moved the closing time: its Save
// put the old hour back, so the notice closed early or stayed open. What
// other tabs write (the cut, the status, the round) is not a change here.
function test_job_opening_setup_save_from_an_older_page_is_refused()
{
	pg_assert_true(function_exists('pg_application_setup_stamp'), 'the settings have a stamp');

	if (!function_exists('pg_application_setup_stamp')) {
		return;
	}

	$program = pg_application_program_decode(array('id' => 5, 'name' => 'Baker', 'status' => 1, 'closes_at' => 1000, 'rounds' => '[{"criteria":[{"id":"c1","weight":100}]}]', 'texts' => '{"accepted":{"subject":"A"}}'));
	$stamp = pg_application_setup_stamp($program);

	pg_assert_true(pg_application_setup_stamp(array('closes_at' => 2000) + $program) !== $stamp, 'a moved closing time');
	pg_assert_true(pg_application_setup_stamp(array('texts' => array()) + $program) !== $stamp, 'a changed e-mail text');
	pg_assert_same($stamp, pg_application_setup_stamp(array('status' => 2, 'round' => 2, 'updated_at' => 9) + $program), 'closing it is no change of the settings');

	$cut = $program;
	$cut['rounds'][0]['cut'] = array('mode' => 'top', 'value' => 3);
	pg_assert_same($stamp, pg_application_setup_stamp($cut), 'nor is the cut');

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_application_program.php');
	pg_assert_contains('name="setup_shown" value="\' . pg_application_setup_stamp($ap_program)', $screen, 'the form posts what it was drawn from');
	$check = strpos($screen, "(\$_POST['setup_shown'] ?? null) !== pg_application_setup_stamp(\$ap_program)");
	pg_assert_true(($check !== false) && ($check < strpos($screen, 'pg_application_program_save($ap_program')), 'compared before the save');
}
