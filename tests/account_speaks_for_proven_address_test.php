<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that an account speaks for an address only once the address is
 * proven: the privacy request sent from My Account and its proof link, the
 * account a support mail is tied to, the requests My Account lists and the
 * page a request's link opens.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_requests.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_request_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/support_requests.php');

// The functions that read the account, with the database answered here:
// $GLOBALS['_speaks'] holds email (null: no account), verified_at (null: the
// upgrade has not added the column), conversation, created.
function _speaks_load()
{
	if (function_exists('PgAccountSpeaks\\ws_mail_sender_records')) {
		return;
	}

	$source = '';

	foreach (array('ws_mail_sender_records', 'pg_privacy_request_account_person', 'pg_privacy_request_account_proof',
		'pg_support_request_account_addresses', 'pg_support_request_account_where', 'pg_support_request_account_rows', 'pg_support_request_find') as $name) {
		$source .= pg_test_function_source($name) . "\n";
	}

	eval('namespace PgAccountSpeaks;
		function pg_proven_email_address($user_id, $email) {
			$email = trim((string) $email);
			return (((int) $user_id > 0) && ($email !== "") && \pg_email_verified_at_counts($GLOBALS["_speaks"]["verified_at"])) ? $email : "";
		}
		function pg_email_address_sql($column, $email) { return $column; }
		function pg_email_addresses_sql($column, array $addresses) { return $addresses ? "(" . $column . " = " . implode(" OR ", $addresses) . ")" : \pg_email_addresses_sql($column, $addresses); }
		function pg_contact_of_person($email, $name, $user_id) { $GLOBALS["_speaks"]["asked"] = $user_id; return 31; }
		function pg_schema_has($table, $column = null) { return true; }
		function pg_support_request_ready() { return true; }
		function pg_support_request_key() { return "key"; }
		function ws_mail_plain_box_ids() { return array(); }
		function ws_mail_box($id) { return array("transport" => "imap", "settings" => ""); }
		function db_items($sql) { $GLOBALS["_speaks"]["sql"] = $sql; return array(); }
		function db_value($sql) {
			if (strpos($sql, "audit_log") !== false) { return json_encode(array("status" => $GLOBALS["_speaks"]["created"] ?? "")); }
			return ($GLOBALS["_speaks"]["email"] === null) ? null : 7;
		}
		function db_item($sql) {
			if (strpos($sql, "ws_mail_conversations") !== false) { return $GLOBALS["_speaks"]["conversation"]; }
			return ($GLOBALS["_speaks"]["email"] === null) ? null
				: array("user_id" => 7, "user_email" => $GLOBALS["_speaks"]["email"], "first_name" => "Ana", "last_name" => "Silva");
		}
		' . $source);
}

function _speaks($verified_at, $more = array())
{
	_speaks_load();
	$GLOBALS['_speaks'] = $more + array('email' => 'ana@example.com', 'verified_at' => $verified_at);
}

// Proven at a time, an account from before the upgrade, no column yet.
function _speaks_counting()
{
	return array('proven' => 1790000000, 'from before the upgrade' => 1, 'the upgrade has not run' => null);
}

function test_a_privacy_request_of_an_account_follows_the_proof()
{
	$now = 1790000000;

	foreach (_speaks_counting() as $label => $verified_at) {
		_speaks($verified_at);
		$row = pg_privacy_request_form_row(array('kind' => 'information'), 'account', \PgAccountSpeaks\pg_privacy_request_account_person(7), $now)['row'];
		pg_assert_same(array('open', $now, pg_privacy_request_due_at($now)), array($row['status'], $row['received_at'], $row['due_at']), $label);
	}

	_speaks(0);
	$out = pg_privacy_request_form_row(array('kind' => 'information', 'email' => 'other@example.com'), 'account', \PgAccountSpeaks\pg_privacy_request_account_person(7), $now);
	$row = $out['row'];

	pg_assert_same(array(), $out['errors']);
	pg_assert_same(array('unproven', 0, pg_privacy_request_sweep_at($now)), array($row['status'], $row['received_at'], $row['due_at']), 'waits for its link');
	pg_assert_same(array('account', 7, 'ana@example.com'), array($row['source'], $row['user_id'], $row['email']), 'staff see the account it came from');
	pg_assert_contains("if (\$row['status'] === 'unproven') {", pg_test_function_source('pg_privacy_request_submit'), 'every unproven request gets its link');
}

function test_which_proof_links_the_page_serves()
{
	foreach (array('confirm', 'expired', 'proven') as $state) {
		pg_assert_true(pg_privacy_request_proof_served(false, array('source' => 'account'), $state), 'from My Account, the form off: ' . $state);
		pg_assert_false(pg_privacy_request_proof_served(false, array('source' => 'form'), $state), 'a visitor\'s, the form off: ' . $state);
		pg_assert_true(pg_privacy_request_proof_served(true, array('source' => 'form'), $state), 'a visitor\'s, the form on: ' . $state);
	}

	pg_assert_false(pg_privacy_request_proof_served(false, array('source' => 'account'), 'invalid'), 'a wrong signature looks like no request');
	pg_assert_false(pg_privacy_request_proof_served(false, null, 'invalid'), 'no request');
	pg_assert_true(pg_privacy_request_proof_served(true, null, 'invalid'), 'the form on says what to do');
}

// The link proves the request, never the account.
function test_the_proof_link_stamps_no_account()
{
	$prove = pg_test_function_source('pg_privacy_request_prove') . pg_test_read_source(PG_FUNCTIONS_DIR . '/privacy_request.php');

	pg_assert_false(strpos($prove, 'pg_user_email_verified_stamp') !== false);
	pg_assert_false(strpos($prove, 'UPDATE user') !== false);
}

function test_the_drawer_says_how_the_address_is_known()
{
	$request = array('id' => 4, 'source' => 'account', 'user_id' => 7, 'email' => 'ana@example.com');

	foreach (_speaks_counting() as $label => $verified_at) {
		_speaks($verified_at, array('created' => 'open'));
		pg_assert_same('proven', \PgAccountSpeaks\pg_privacy_request_account_proof($request), $label);
	}

	_speaks(0, array('created' => 'open'));
	pg_assert_same('unproven', \PgAccountSpeaks\pg_privacy_request_account_proof($request), 'opened before its address was proven');
	_speaks(0, array('created' => 'unproven'));
	pg_assert_same('link', \PgAccountSpeaks\pg_privacy_request_account_proof($request), 'its own link was opened');
	_speaks(1, array('created' => 'open', 'email' => 'new@example.com'));
	pg_assert_same('changed', \PgAccountSpeaks\pg_privacy_request_account_proof($request), 'another address now');
	_speaks(1, array('created' => 'open', 'email' => null));
	pg_assert_same('changed', \PgAccountSpeaks\pg_privacy_request_account_proof($request), 'the account is gone');
	pg_assert_same('', \PgAccountSpeaks\pg_privacy_request_account_proof(array('source' => 'form') + $request), 'a visitor\'s request');

	foreach (array('address', 'hint') as $text) {
		$texts = array();

		foreach (array('link', 'proven', 'unproven', 'changed') as $proof) {
			$texts[] = pg_privacy_request_source_text('account', $text, $proof);
		}

		pg_assert_same(4, count(array_unique(array_filter($texts, 'strlen'))), 'each has its own words: ' . $text);
		pg_assert_same(pg_privacy_request_source_text('form', $text), $texts[0], 'an opened link reads as a visitor\'s: ' . $text);
	}
}

function test_a_support_mail_is_tied_to_a_proven_account()
{
	foreach (_speaks_counting() as $label => $verified_at) {
		_speaks($verified_at);
		pg_assert_same(array('contact_id' => 31, 'user_id' => 7), \PgAccountSpeaks\ws_mail_sender_records('pass', 'ana@example.com', 'Ana Silva'), $label);
	}

	_speaks(0);
	pg_assert_same(array('contact_id' => 31, 'user_id' => 0), \PgAccountSpeaks\ws_mail_sender_records('pass', 'ana@example.com', 'Ana Silva'), 'the contact alone');
	pg_assert_same(7, $GLOBALS['_speaks']['asked'], 'the contact is found as for any account');

	_speaks(1);
	pg_assert_same(array('contact_id' => 0, 'user_id' => 0), \PgAccountSpeaks\ws_mail_sender_records('none', 'ana@example.com', 'Ana Silva'), 'a sender nobody vouched for');
	pg_assert_contains('ws_mail_sender_records($auth, $from_email, $from_name)', pg_test_function_source('ws_mail_ingest'), 'the intake asks it');
}

function test_my_account_lists_mail_requests_of_a_proven_address()
{
	foreach (_speaks_counting() as $label => $verified_at) {
		_speaks($verified_at);
		\PgAccountSpeaks\pg_support_request_account_rows(7);
		pg_assert_contains("(c.customer_email = ", $GLOBALS['_speaks']['sql'], $label . ': those of the address');
		pg_assert_contains('ana@example.com', $GLOBALS['_speaks']['sql'], $label);
	}

	_speaks(0);
	\PgAccountSpeaks\pg_support_request_account_rows(7);
	pg_assert_contains("AND ((1 = 0) OR c.source IN ('form', 'chat'))", $GLOBALS['_speaks']['sql'], 'the ones it sent itself');
	pg_assert_same(array(), array_diff(pg_support_request_own_sources(), ws_mail_sources()), 'doors the Workspace knows');
}

// The link was mailed to the conversation's address: it needs no other proof.
function test_a_signed_link_opens_its_conversation_whoever_it_is_tied_to()
{
	$opens = function ($verified_at, $source, $user_id = 7, $more = array(), $token = null) {
		_speaks($verified_at, $more + array('conversation' => array('id' => 9, 'box_id' => 2, 'created_at' => 1700000000,
			'customer_email' => 'ana@example.com', 'user_id' => $user_id, 'source' => $source)));
		$found = \PgAccountSpeaks\pg_support_request_find('9', ($token === null) ? pg_support_request_token(9, 1700000000, 'key') : $token);

		return is_array($found) && ($found['conversation']['id'] === 9);
	};

	foreach (_speaks_counting() + array('not proven' => 0) as $label => $verified_at) {
		foreach (ws_mail_sources() as $source) {
			pg_assert_true($opens($verified_at, $source), $label . ', ' . $source);
		}
	}

	pg_assert_true($opens(0, 'mail', 0), 'tied to no account');
	pg_assert_true($opens(0, 'mail', 7, array('email' => null)), 'the account is gone');

	foreach (array('proven' => 1790000000, 'not proven' => 0) as $label => $verified_at) {
		pg_assert_false($opens($verified_at, 'mail', 7, array(), pg_support_request_token(10, 1700000000, 'key')), $label . ': the link of another conversation');
		pg_assert_false($opens($verified_at, 'mail', 7, array(), pg_support_request_token(9, 1700000001, 'key')), $label . ': the link of an earlier row of this number');
	}
}

function test_the_request_page_shows_its_conversation_alone()
{
	$html = pg_support_request_page_html(
		array('id' => 9, 'subject' => 'Lieferung', 'status' => 'open', 'user_id' => 7, 'contact_id' => 31,
			'customer_email' => 'ana@example.com', 'customer_name' => 'Ana Silva'),
		array(array('direction' => 'in', 'from_email' => 'ana@example.com', 'from_name' => 'Ana Silva', 'body_text' => 'Wo ist es?',
			'sent_at' => 1700000000, 'created_at' => 1700000000)),
		array('action' => '/support_request.php?c=9&t=x', 'date_format' => 'Y-m-d')
	);

	pg_assert_contains('Wo ist es?', $html, 'the mail');
	pg_assert_contains('name="reply"', $html, 'the Reply box');

	foreach (array('ana@example.com', 'Ana Silva', '<a ') as $absent) {
		pg_assert_false(strpos($html, $absent) !== false, 'not on the page: ' . $absent);
	}
}
