<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the addresses a watcher e-mail about a new comment goes to
 * (pg_comment_watcher_addresses() in includes/fn/comments.php): every
 * watcher once, never the comment's own writer, and the query in
 * send_comment_email_to_watchers() (includes/fn/mail.php) that gives it the
 * writer. The e-mail is sent when the comment is posted and again when a
 * moderator or the scheduled job publishes it.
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

function comment_watcher_mail_test_row($user_id, $user_email, $watcher_email)
{
	return array('user_id' => $user_id, 'user_email_address' => $user_email, 'watcher_email_address' => $watcher_email);
}

// A watcher connected to a user is written to at the user's address, any
// other at its own; the writer is left out.
function test_comment_watcher_addresses()
{
	$watchers = array(
		comment_watcher_mail_test_row('4', 'writer@example.com', ''),
		comment_watcher_mail_test_row('5', 'ann@example.com', ''),
		comment_watcher_mail_test_row('0', '', 'list@example.com'),
		comment_watcher_mail_test_row('6', 'bob@example.com', 'old@example.com'),
	);

	pg_assert_same(array('ann@example.com', 'list@example.com', 'bob@example.com'), pg_comment_watcher_addresses($watchers, 4, 'writer@example.com'), 'everyone but the writer');
	pg_assert_same(array('writer@example.com', 'ann@example.com', 'list@example.com', 'bob@example.com'), pg_comment_watcher_addresses($watchers, 0, ''), 'a guest\'s comment: every watcher');
	pg_assert_same(array('ann@example.com', 'list@example.com', 'bob@example.com'), pg_comment_watcher_addresses($watchers, '4', ''), 'the writer\'s own watcher row, by user');

	// A row that is no user of the writer but carries their address.
	$by_address = array(
		comment_watcher_mail_test_row('0', '', ' Writer@Example.com '),
		comment_watcher_mail_test_row('5', 'ann@example.com', ''),
	);
	pg_assert_same(array('ann@example.com'), pg_comment_watcher_addresses($by_address, 4, 'writer@example.com'), 'the writer\'s address, whatever its case');

	$twice = array(
		comment_watcher_mail_test_row('5', 'ann@example.com', ''),
		comment_watcher_mail_test_row('0', '', 'ANN@example.com'),
		comment_watcher_mail_test_row('7', '', ''),
	);
	pg_assert_same(array('ann@example.com'), pg_comment_watcher_addresses($twice, 0, ''), 'one e-mail per address, none to a row without one');

	pg_assert_same(array(), pg_comment_watcher_addresses(null, 4, 'writer@example.com'), 'no watchers');
	pg_assert_same(array('ann@example.com'), pg_comment_watcher_addresses(array('x', comment_watcher_mail_test_row(array(), 'ann@example.com', null)), array(), null), 'what is no row or no value');
}

// The sender reads the writer and each watcher's user, and lets the list
// above choose the addresses.
function test_comment_watcher_mail_sender()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/mail.php');
	$start = strpos($source, 'function send_comment_email_to_watchers(');
	$end = ($start === false) ? false : strpos($source, "\nfunction ", $start + 1);
	$body = (($start === false) || ($end === false)) ? '' : substr($source, $start, $end - $start);

	pg_assert_contains('comments.created_user_id', $body, 'the writer');
	pg_assert_contains('LEFT JOIN user AS writer ON comments.created_user_id = writer.user_id', $body, 'and their address');
	pg_assert_contains('watchers.user_id', $body, 'each watcher\'s user');
	pg_assert_contains("foreach (pg_comment_watcher_addresses(\$watchers, \$writer_user_id, \$writer_email) as \$to) {", $body, 'the addresses come from the list');
}

// Only a watcher who may open the page right now is written to: anybody on
// a public page, on any other page only a watcher tied to a user who holds
// the page's access; a bare address gets nothing there. The watch row stays.
function test_comment_watchers_with_access()
{
	$kept = comment_watcher_mail_test_row('5', 'ann@example.com', '');
	$taken = comment_watcher_mail_test_row('6', 'bob@example.com', '');
	$bare = comment_watcher_mail_test_row('0', '', 'list@example.com');
	$watchers = array($kept, $taken, $bare);
	$asked = array();
	$can_view = function ($user_id) use (&$asked) {
		$asked[] = $user_id;
		return $user_id === 5;
	};

	pg_assert_same(array($kept), pg_comment_watchers_with_access($watchers, false, $can_view), 'a page that needs access: only the watcher who holds it');
	pg_assert_same(array(5, 6), $asked, 'each watcher\'s user is asked, a bare address never');

	$asked = array();
	pg_assert_same($watchers, pg_comment_watchers_with_access($watchers, true, $can_view), 'a public page: every watcher');
	pg_assert_same(array(), $asked, 'nobody is asked on a public page');

	$none = function ($user_id) {
		return false;
	};
	pg_assert_same(array(), pg_comment_watchers_with_access(array($taken), false, $none), 'a watcher whose access was taken: no mail');
	pg_assert_same(array(), pg_comment_watchers_with_access(null, false, $none), 'no watchers');
	pg_assert_same(array(), pg_comment_watchers_with_access(array('x', array('user_id' => array())), false, $can_view), 'what is no row or no user');
}

// A record view that only signed-in visitors may open makes the page one
// that needs a login for the mail, even in a public folder; a record view
// open to the record's submitter keeps its folder's rule, since that view
// lets the record's watcher in by its own rule (a bare address there is the
// guest who sent the form in that session).
function test_comment_watcher_page_public()
{
	pg_assert_true(pg_comment_watcher_page_public('public', null), 'a public page without a record view');
	pg_assert_true(pg_comment_watcher_page_public('public', 'public'), 'a public record view');
	pg_assert_true(!pg_comment_watcher_page_public('public', 'logged_in'), 'a record view for signed-in visitors needs a login');
	pg_assert_true(pg_comment_watcher_page_public('public', 'submitter_only'), 'a record view for its submitter keeps its folder\'s rule');
	pg_assert_true(!pg_comment_watcher_page_public('private', null), 'a private folder');
	pg_assert_true(!pg_comment_watcher_page_public('registration', 'submitter_only'), 'a registration folder');
	pg_assert_true(!pg_comment_watcher_page_public('membership', 'logged_in'), 'a membership folder');
}

// Under a record view for signed-in visitors only a watcher tied to an
// active user gets the mail: a bare address none, a disabled account none
// (pg_comment_watcher_can_view() refuses it). Under a record view for its
// submitter every watcher of a public folder gets it, as before.
function test_comment_watchers_under_record_view_access()
{
	$active = comment_watcher_mail_test_row('5', 'ann@example.com', '');
	$disabled = comment_watcher_mail_test_row('6', 'bob@example.com', '');
	$bare = comment_watcher_mail_test_row('0', '', 'guest@example.com');
	$watchers = array($active, $disabled, $bare);
	$can_view = function ($user_id) {
		return $user_id === 5;
	};

	pg_assert_same(array($active), pg_comment_watchers_with_access($watchers, pg_comment_watcher_page_public('public', 'logged_in'), $can_view), 'logged_in: only the active user');
	pg_assert_same($watchers, pg_comment_watchers_with_access($watchers, pg_comment_watcher_page_public('public', 'submitter_only'), $can_view), 'submitter_only: every watcher, as before');
	pg_assert_same($watchers, pg_comment_watchers_with_access($watchers, pg_comment_watcher_page_public('public', null), $can_view), 'no record view: every watcher, as before');
}

// The sender holds the watchers to the page's own view access before it
// chooses the addresses, on every kind of thread (page, form record,
// product review).
function test_comment_watcher_mail_sender_access()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/mail.php');
	$start = strpos($source, 'function send_comment_email_to_watchers(');
	$end = ($start === false) ? false : strpos($source, "\nfunction ", $start + 1);
	$body = (($start === false) || ($end === false)) ? '' : substr($source, $start, $end - $start);

	pg_assert_contains('page.page_folder', $body, 'the page\'s folder');
	$filter = strpos($body, 'pg_comment_watchers_with_access($watchers, ');
	pg_assert_true($filter !== false, 'the watchers are held to the page\'s access');
	pg_assert_true(($filter !== false) && ($filter < strpos($body, 'foreach (pg_comment_watcher_addresses(')), 'before the addresses are chosen');
	pg_assert_contains('pg_comment_watcher_page_public(pg_page_is_draft($page_folder) ? \'private\' : get_access_control_type($page_folder), ', $body, 'a public page needs nobody asked');
	pg_assert_contains("(\$item_type == 'submitted_form') ? pg_comment_record_view_access(\$page_id) : null", $body, 'a form record asks the record view of the thread\'s own page');
	pg_assert_contains('pg_comment_watcher_can_view($page_folder, $user_id, $page_id)', $body, 'each watcher\'s user through the page\'s own access');

	$comments = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/comments.php');
	$start = strpos($comments, 'function pg_comment_watcher_can_view(');
	$end = ($start === false) ? false : strpos($comments, "\nfunction ", $start + 1);
	$check = (($start === false) || ($end === false)) ? '' : substr($comments, $start, $end - $start);
	pg_assert_contains('pg_page_person_view_access(', $check, 'the rule pg_page_view_access() applies');
	pg_assert_contains('pg_user_id_is_disabled(', $check, 'a disabled account opens nothing');
	pg_assert_contains('pg_load_user_row(', $check, 'the watcher\'s own role and membership');
}

// A form record's watchers get no mail while the record view on its page
// would answer the record with 404: the e-mail page shows a record by id,
// past the record view's filters, so the mail would carry a draft. Any
// other thread, a page without a record view and a live record send it.
function test_comment_watcher_record_live()
{
	pg_assert_true(pg_comment_watcher_record_live('submitted_form', 'pass'), 'a live record: mail');
	pg_assert_true(!pg_comment_watcher_record_live('submitted_form', 'rows'), 'a record the filters hide (a draft): no mail');
	pg_assert_true(!pg_comment_watcher_record_live('submitted_form', 'closed'), 'a record view closed by its filters: no mail');
	pg_assert_true(!pg_comment_watcher_record_live('submitted_form', 'error'), 'a failed filter query: no mail');
	pg_assert_true(!pg_comment_watcher_record_live('submitted_form', 'none'), 'no record of the view\'s form: no mail');
	pg_assert_true(pg_comment_watcher_record_live('submitted_form', null), 'a page without a record view (a form item view page): mail');
	pg_assert_true(pg_comment_watcher_record_live('', 'rows'), 'a page thread: mail');
	pg_assert_true(pg_comment_watcher_record_live('product', 'rows'), 'a product review: mail');
}

// The sender asks the record view on the thread's own page before it reads
// the watchers; the sender's and the staff mails are other functions and
// keep the e-mail page's bypass.
function test_comment_watcher_mail_sender_record_live()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/mail.php');
	$start = strpos($source, 'function send_comment_email_to_watchers(');
	$end = ($start === false) ? false : strpos($source, "\nfunction ", $start + 1);
	$body = (($start === false) || ($end === false)) ? '' : substr($source, $start, $end - $start);

	$live = strpos($body, 'pg_comment_watcher_record_live($item_type, ');
	pg_assert_true($live !== false, 'the record is asked about');
	pg_assert_true(($live !== false) && ($live < strpos($body, 'FROM watchers')), 'before the watchers are read');
	pg_assert_contains('pg_comment_record_view_state($page_id, $item_id)', $body, 'the record view of the thread\'s own page');

	$comments = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/comments.php');
	$start = strpos($comments, 'function pg_comment_record_view_state(');
	$end = ($start === false) ? false : strpos($comments, "\nfunction ", $start + 1);
	$check = (($start === false) || ($end === false)) ? '' : substr($comments, $start, $end - $start);
	pg_assert_contains("pg_sw_page_widget(\$page_id, 'form_item_view')", $check, 'the page\'s record view');
	pg_assert_contains('pg_sw_record_filter_state(', $check, 'the rule the page answers with');
	pg_assert_true(strpos($check, 'pg_sw_record_filter_bypass(') === false, 'no e-mail bypass');
}

function comment_watcher_mail_test_account($user_id, $email, $disabled_at)
{
	return array('user_id' => (string) $user_id, 'user_email' => $email, 'user_disabled_at' => (string) $disabled_at);
}

// On a public page every watcher is written to but one whose account is
// disabled: by the user of the row, and for a bare address by the accounts
// that carry it. An address without an account keeps its e-mails.
function test_comment_watchers_disabled_accounts()
{
	$enabled = comment_watcher_mail_test_row('5', 'ann@example.com', '');
	$disabled = comment_watcher_mail_test_row('6', 'bob@example.com', '');
	$guest = comment_watcher_mail_test_row('0', null, 'guest@example.com');
	$typed = comment_watcher_mail_test_row('0', null, ' Bob@Example.com ');
	$shared = comment_watcher_mail_test_row('0', null, 'office@example.com');
	$asked = array();
	$stamp = 1766500000;
	$accounts = function ($user_ids, $addresses) use (&$asked, &$stamp) {
		$asked[] = array($user_ids, $addresses);

		return array(
			comment_watcher_mail_test_account(5, 'ann@example.com', 0),
			comment_watcher_mail_test_account(6, 'bob@example.com', $stamp),
			comment_watcher_mail_test_account(8, 'office@example.com', 1766500000),
			comment_watcher_mail_test_account(9, 'office@example.com', 0),
		);
	};
	$nobody = function ($user_id) {
		return false;
	};
	$watchers = array($enabled, $disabled, $guest, $typed, $shared);

	pg_assert_same(array($enabled, $guest, $shared), pg_comment_watchers_with_access($watchers, true, $nobody, $accounts), 'a disabled account gets none, by its user or its address');
	pg_assert_same(array(array(array(5, 6), array('guest@example.com', 'Bob@Example.com', 'office@example.com'))), $asked, 'the accounts are asked for once, for all rows');

	$stamp = 0;
	pg_assert_same($watchers, pg_comment_watchers_with_access($watchers, true, $nobody, $accounts), 'the account enabled again: every row, as it was');

	$asked = array();
	pg_assert_same(array(), pg_comment_watchers_with_access(array(), true, $nobody, $accounts), 'no watchers');
	pg_assert_same(array(), pg_comment_watchers_with_access($watchers, false, $nobody, $accounts), 'a page that needs access keeps its own rule');
	pg_assert_same(array(), $asked, 'and nobody\'s account is asked for');

	$none = function ($user_ids, $addresses) {
		return array();
	};
	pg_assert_same($watchers, pg_comment_watchers_with_access($watchers, true, $nobody, $none), 'a database without the disabled stamp: every watcher');
}

// An address is a disabled account's when accounts carry it and none of them
// is enabled.
function test_comment_address_disabled()
{
	$accounts = array(
		comment_watcher_mail_test_account(6, 'Bob@example.com', 1766500000),
		comment_watcher_mail_test_account(8, 'office@example.com', 1766500000),
		comment_watcher_mail_test_account(9, 'office@example.com', 0),
		comment_watcher_mail_test_account(10, null, 1766500000),
	);

	pg_assert_true(pg_comment_address_disabled('bob@example.com', $accounts), 'a disabled account\'s address, whatever its case');
	pg_assert_true(!pg_comment_address_disabled('office@example.com', $accounts), 'one of two accounts is enabled');
	pg_assert_true(!pg_comment_address_disabled('guest@example.com', $accounts), 'an address without an account');
	pg_assert_true(!pg_comment_address_disabled('', $accounts), 'no address is no account without one');
	pg_assert_true(!pg_comment_address_disabled(null, $accounts), 'no value');
	pg_assert_true(!pg_comment_address_disabled('bob@example.com', array()), 'no account');
}

// The submitter's e-mail reads its address through the rule above, inside the
// sender every path that publishes a comment calls.
function test_comment_submitter_mail_sender_disabled_account()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/mail.php');
	$start = strpos($source, 'function send_comment_email_to_custom_form_submitter(');
	$end = ($start === false) ? false : strpos($source, "\nfunction ", $start + 1);
	$body = (($start === false) || ($end === false)) ? '' : substr($source, $start, $end - $start);

	pg_assert_contains('$email_address = pg_comment_submitter_address($item_id);', $body, 'the address of an enabled account, or of none');
	pg_assert_true(strpos($body, 'get_submitter_email_address(') === false, 'not the bare address');

	$comments = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/comments.php');
	$start = strpos($comments, 'function pg_comment_submitter_address(');
	$end = ($start === false) ? false : strpos($comments, "\n}\n", $start);
	$reader = (($start === false) || ($end === false)) ? '' : substr($comments, $start, $end - $start);
	pg_assert_contains('get_submitter_email_address($form_id)', $reader, 'the submitter\'s address, as every other reader gets it');
	pg_assert_contains('pg_comment_address_disabled($address, pg_comment_mail_accounts(', $reader, 'held to the accounts that carry it');
}
