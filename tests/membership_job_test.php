<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for membership_job.php. A member is marked as warned
 * (contacts.warning_expiration_date) so the expiration warning goes out once
 * for each expiration date; the mark must follow a warning that left, or a
 * mail server that was down for the night stops the warning for good. A mail
 * that can never leave (a malformed address) is marked too, so it is not
 * tried and logged again every day.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/signin.php');

function _membership_job_source()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/membership_job.php');
}

function test_membership_warning_marked_only_after_the_mail_left()
{
	$source = _membership_job_source();

	$send = strpos($source, '$sent = email(array(');
	$check = strpos($source, 'if (!$sent && !pg_mail_last_error_permanent()) {');
	$mark = strpos($source, 'UPDATE contacts SET warning_expiration_date = ?');

	pg_assert_true($send !== false, 'the result of email() is kept');
	pg_assert_true(($check !== false) && ($send < $check), 'a failed mail is checked after the send');
	pg_assert_true(($mark !== false) && ($check < $mark), 'the member is marked as warned after the check');

	$skip = substr($source, $check, $mark - $check);
	pg_assert_true(strpos($skip, 'continue;') !== false, 'a mail that may still leave is tried again on the next run');
}

function test_membership_warning_failure_notice_only_when_final()
{
	$source = _membership_job_source();

	// A failure that the next run retries sends the site no notice each day.
	pg_assert_true(strpos($source, "'notify_sender' => 'permanent'") !== false, 'the sender hears only of a mail that can never leave');
}

function test_membership_warning_log_counts_mails_sent()
{
	$source = _membership_job_source();

	pg_assert_true(strpos($source, "'vars' => array(\$sent_count)") !== false, 'the activity log counts the warnings sent');
	pg_assert_true(strpos($source, 'if ($sent_count > 0) {') !== false, 'nothing is logged when no warning left');
}

function test_membership_warning_once_per_address_and_date()
{
	$source = _membership_job_source();

	// Two member contacts of one address with the same expiration date (a
	// duplicate contact) get the same body and subject: one mail, both marked.
	$key = strpos($source, "\$warned_key = mb_strtolower(trim(\$contact['email_address'])) . '|' . \$contact['expiration_date'];");
	$skip = strpos($source, 'if (!isset($warned[$warned_key])) {');
	$send = strpos($source, '$sent = email(array(');

	pg_assert_true($key !== false, 'the address and the date make the key');
	pg_assert_true(($skip !== false) && ($key < $skip) && ($skip < $send), 'a key already mailed in this run is not mailed again');
	pg_assert_true(strpos($source, '$warned[$warned_key] = true;') !== false, 'a mailed key is remembered');
}

function test_membership_group_removal_reads_the_link_row()
{
	$source = _membership_job_source();

	// A link row whose contact is gone has no contacts.id: the row's own
	// contact_id removes it, instead of an empty id that matched nothing
	// and was logged as removed on every run.
	pg_assert_true(strpos($source, 'SELECT contacts_contact_groups_xref.contact_id AS id') !== false, 'the removal reads the link row\'s contact id');
	pg_assert_false(strpos($source, "\"SELECT contacts.id\n        FROM contacts_contact_groups_xref") !== false, 'not the joined contact\'s id');
}

function test_membership_warning_page_renders_without_a_request()
{
	$source = _membership_job_source();

	// Run by cron the job has no request, so init.php defines no
	// REQUEST_URL; a warning page holding a custom form (the starter
	// footer's newsletter form) read it and stopped the job with a fatal
	// error before any member was warned or removed from the group.
	$guard = strpos($source, "if (!defined('REQUEST_URL')) {");
	$render = strpos($source, 'get_page_content(MEMBERSHIP_EXPIRATION_WARNING_EMAIL_PAGE_ID');

	pg_assert_true($guard !== false, 'the job defines REQUEST_URL when no request did');
	pg_assert_true(($guard !== false) && ($render !== false) && ($guard < $render), 'before the warning page is rendered');
}

function test_membership_warning_page_binned_counts_as_no_page()
{
	// A page in the Recycle Bin counts as no page, as a deleted one does.
	pg_assert_same('binned', pg_membership_warning_page_state(12, true, true), 'a binned page');
	pg_assert_same('missing', pg_membership_warning_page_state(12, false, false), 'a deleted page');
	pg_assert_same('missing', pg_membership_warning_page_state(0, false, false), 'no page chosen');
	pg_assert_same('ok', pg_membership_warning_page_state(12, true, false), 'a live page');
}

function test_membership_warning_job_skips_a_binned_page()
{
	$source = _membership_job_source();

	$state = strpos($source, 'pg_membership_warning_page_state(');
	$binned = strpos($source, 'pg_recycle_page_binned(');
	$select = strpos($source, 'SELECT\n                id,\n                email_address');
	$log = strpos($source, "lang('The membership expiration warning e-mail page is in the Recycle Bin, so no warning was sent.')");
	$group = strpos($source, 'SELECT id FROM contact_groups WHERE id = ?');

	pg_assert_true(($state !== false) && ($binned !== false), 'the job asks whether the page is binned');
	pg_assert_true(($select === false) || ($state < $select), 'before members are read');
	pg_assert_true(($log !== false) && ($log < $group), 'a binned page is written to the Site Log');
	pg_assert_true(strpos($source, "if (\$warning_page_state === 'ok') {") !== false, 'members are warned and marked only for a live page');
}

// A membership group filled by rules is changed by its rules alone: the job
// takes out only the rows put there by hand, a form or a product. Before, it
// took out the rule's own rows too, and the next recompute put back those
// its rule still chose, announcing them as joining again every day.
function test_membership_group_removal_leaves_rule_rows()
{
	$source = _membership_job_source();
	$select = strpos($source, 'SELECT contacts_contact_groups_xref.contact_id AS id');
	$delete = strpos($source, "DELETE FROM contacts_contact_groups_xref");

	pg_assert_true(($select !== false) && ($delete !== false), 'the removal reads and deletes the link rows');
	pg_assert_true(strpos(substr($source, $select, $delete - $select), '$membership_not_rule') !== false, 'the contacts read leave rule rows out');
	pg_assert_true(strpos(substr($source, $delete, 400), '$membership_not_rule') !== false, 'the delete leaves rule rows alone');
	pg_assert_true(strpos($source, "\$membership_not_rule = pg_audience_ready() ? \" AND (contacts_contact_groups_xref.source <> 'rule')\" : '';") !== false, 'only once the upgrade added the source column');
}

// The dates whose warning no run could send: after the last finished run,
// before today. A job that ran yesterday missed none.
function test_membership_warning_missed_dates_of_a_gap()
{
	$now = mktime(3, 0, 0, 12, 10, 2026);

	pg_assert_same(array(), pg_membership_warning_missed_dates(mktime(3, 0, 0, 12, 9, 2026), $now), 'ran yesterday');
	pg_assert_same(array(), pg_membership_warning_missed_dates(mktime(1, 0, 0, 12, 10, 2026), $now), 'ran today');
	pg_assert_same(array('2026-12-06', '2026-12-09'), pg_membership_warning_missed_dates(mktime(3, 0, 0, 12, 5, 2026), $now), 'stood still from the 5th');
	pg_assert_same(array(), pg_membership_warning_missed_dates(0, $now), 'never finished: nothing to say');
}

// The members of those dates never warned are told in the Site Log.
function test_membership_warning_missed_members_are_logged()
{
	$source = _membership_job_source();
	$read = strpos($source, 'pg_membership_warning_missed_dates(');
	$removed = strpos($source, 'DELETE FROM contacts_contact_groups_xref');

	pg_assert_true(($read !== false) && ($read < $removed), 'read before the members leave the group');
	pg_assert_true(strpos($source, 'ended while the membership job was not running') !== false, 'the Site Log says so');
}

// The mail server's answer takes seconds; a database restarted meanwhile
// left the member unmarked and the next run mailed the warning again.
function test_membership_warning_waits_for_the_database_before_the_mark()
{
	$source = _membership_job_source();
	$send = (int) strpos($source, '$sent = email(array(');
	$mark = (int) strpos($source, 'UPDATE contacts SET warning_expiration_date = ?');

	pg_assert_contains('pg_db_guard_wait_back(', substr($source, $send, $mark - $send));
}
