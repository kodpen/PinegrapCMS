<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for New Campaign's "People who got a campaign" choice
 * (includes/fn/email_campaign_got.php): who counts as having got a campaign,
 * who of them is left out of the next one and why, the line that says so,
 * the picker's kind for the campaigns, and Edit Campaign's "Send a
 * correction". No database.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_got.php');

// A recipient row beside one contact with its address, as the query reads it.
function email_campaign_got_test_row($address, $stored, $contact, $opt_in = 1, $extra = array())
{
	return $extra + array('email_address' => $address, 'stored_contact_id' => $stored, 'contact_id' => $contact, 'opt_in' => $opt_in, 'refused' => ((int) $opt_in === 0) ? 1 : 0, 'iys_refused' => 0);
}

function email_campaign_got_test_sort($rows, $facts = array(), $purpose = 'commercial')
{
	return pg_email_campaign_got_sort($rows, $purpose, $facts);
}

function test_email_campaign_got_counts_only_delivered_rows()
{
	pg_assert_same("(email_recipients.complete = '1') AND (email_recipients.failed = '0')", pg_email_campaign_got_condition(true), 'a given-up or suppressed row is complete and failed');
	pg_assert_same("(email_recipients.complete = '1')", pg_email_campaign_got_condition(false), 'a site without the retry columns');

	$sorted = email_campaign_got_test_sort(array(
		email_campaign_got_test_row('anna@example.de', 1, 1),
		email_campaign_got_test_row('bob@example.com', 2, 2),
	), array('bounced' => array('bob@example.com' => true)));

	pg_assert_same(1, $sorted['total'], 'mail that came back was not got');
	pg_assert_same(array('anna@example.de'), $sorted['recipients']);
}

function test_email_campaign_got_reaches_exactly_those_three()
{
	$sorted = email_campaign_got_test_sort(array(
		email_campaign_got_test_row('Anna@Example.de', 1, 1),
		email_campaign_got_test_row('bob@example.com', 2, 2),
		email_campaign_got_test_row('jörg@example.de', 3, 3),
	));

	pg_assert_same(array('anna@example.de', 'bob@example.com', 'jörg@example.de'), $sorted['recipients']);
	pg_assert_same(array('anna@example.de' => 1, 'bob@example.com' => 2, 'jörg@example.de' => 3), $sorted['contact_ids'], 'each with its contact, so the send reads the opt-out again');
	pg_assert_same(array(), $sorted['left']);
}

function test_email_campaign_got_one_mail_an_address()
{
	$sorted = email_campaign_got_test_sort(array(
		email_campaign_got_test_row('anna@example.de', 5, 4, 0),
		email_campaign_got_test_row('anna@example.de', 5, 5),
		email_campaign_got_test_row('ANNA@example.de', 0, 4, 0),
	));

	pg_assert_same(1, $sorted['total'], 'two contacts and two rows of an address are one person');
	pg_assert_same(array('anna@example.de' => 5), $sorted['contact_ids'], 'the contact that is opted in');
}

function test_email_campaign_got_leaves_out_who_a_campaign_leaves_out()
{
	$rows = array(
		email_campaign_got_test_row('stays@example.com', 1, 1),
		email_campaign_got_test_row('out@example.com', 2, 2, 0),
		email_campaign_got_test_row('list@example.com', 3, 3),
		email_campaign_got_test_row('iys@example.com', 4, 4, 1, array('iys_refused' => 1)),
		email_campaign_got_test_row('blocked@example.com', 5, 5),
		email_campaign_got_test_row('gone@example.com', 6, null, null, array('refused' => null, 'iys_refused' => null)),
	);
	$facts = array('left_lists' => array('list@example.com' => true), 'blocked' => array('blocked@example.com' => true));

	$sorted = email_campaign_got_test_sort($rows, $facts);
	pg_assert_same(array('stays@example.com'), $sorted['recipients']);
	pg_assert_same(6, $sorted['total']);
	pg_assert_same(array('gone' => 1, 'opted_out' => 3, 'blocked' => 1), $sorted['left']);

	$sorted = email_campaign_got_test_sort($rows, $facts, 'transactional');
	pg_assert_same(array('stays@example.com', 'out@example.com', 'list@example.com', 'iys@example.com'), $sorted['recipients'], 'a transactional campaign reaches opted-out contacts, never a blocked address');
	pg_assert_same(array('gone' => 1, 'blocked' => 1), $sorted['left']);
}

function test_email_campaign_got_keeps_to_the_groups_of_a_user()
{
	$rows = array(
		email_campaign_got_test_row('mine@example.com', 1, 1),
		email_campaign_got_test_row('theirs@example.com', 2, 2),
		email_campaign_got_test_row('theirs-out@example.com', 3, 3, 0),
		// Two contacts: the one the person reaches is opted out.
		email_campaign_got_test_row('both@example.com', 4, 4),
		email_campaign_got_test_row('both@example.com', 4, 5, 0),
	);
	$sorted = email_campaign_got_test_sort($rows, array('reach' => array(1 => true, 5 => true)));

	pg_assert_same(array('mine@example.com'), $sorted['recipients']);
	pg_assert_same(array('group' => 2, 'opted_out' => 1), $sorted['left'], 'the opt-out of a contact out of reach is not told');
}

function test_email_campaign_got_typed_address()
{
	$sorted = email_campaign_got_test_sort(array(
		email_campaign_got_test_row('typed@example.com', 0, null, null, array('refused' => null)),
		// New Campaign makes a contact that nobody asked for a typed address.
		email_campaign_got_test_row('unasked@example.com', 0, 7, 0, array('refused' => 0)),
		email_campaign_got_test_row('refused@example.com', 0, 8, 0),
	), array('reach' => array()));

	pg_assert_same(array('typed@example.com', 'unasked@example.com'), $sorted['recipients'], 'a typed address is sent as entered');
	pg_assert_same(array(), $sorted['contact_ids'], 'and stored as typed: its contact would drop it at the send');
	pg_assert_same(array('opted_out' => 1), $sorted['left'], 'unless the person said no');
}

function test_email_campaign_got_line()
{
	pg_assert_same('Everyone who got it gets this one: 3.', pg_email_campaign_got_line(array('total' => 3, 'recipients' => array('a', 'b', 'c'), 'left' => array())));
	pg_assert_same(
		'3 of the 6 who got it get this one. Left out: 2 opted out, 1 not reachable after a bounce or complaint.',
		pg_email_campaign_got_line(array('total' => 6, 'recipients' => array('a', 'b', 'c'), 'left' => array('opted_out' => 2, 'blocked' => 1)))
	);
	pg_assert_same(
		'0 of the 2 who got it get this one. Left out: 1 no longer in Contacts, 1 in no contact group you may use.',
		pg_email_campaign_got_line(array('total' => 2, 'recipients' => array(), 'left' => array('gone' => 1, 'group' => 1)))
	);
}

function test_email_campaign_got_who_may_choose_a_campaign()
{
	$row = array('type' => 'manual', 'status' => 'paused', 'created_user_id' => '7');

	pg_assert_true(pg_email_campaign_got_allowed($row, array('id' => 1, 'role' => 2)), 'a stopped campaign');
	pg_assert_true(pg_email_campaign_got_allowed($row, array('id' => 7, 'role' => 3)), 'a User their own');
	pg_assert_false(pg_email_campaign_got_allowed($row, array('id' => 8, 'role' => 3)), 'as Edit Campaign opens only their own');
	pg_assert_true(pg_email_campaign_got_allowed(array('status' => 'complete') + $row, array('id' => 1, 'role' => 0)));
	pg_assert_true(pg_email_campaign_got_allowed(array('status' => 'cancelled') + $row, array('id' => 1, 'role' => 0)));
	pg_assert_false(pg_email_campaign_got_allowed(array('status' => 'ready') + $row, array('id' => 1, 'role' => 0)), 'one still going out reaches more people while the next is written');
	pg_assert_false(pg_email_campaign_got_allowed(array('type' => 'automatic') + $row, array('id' => 1, 'role' => 0)), 'an automatic campaign is one message to one person');
	pg_assert_false(pg_email_campaign_got_allowed(null, array('id' => 1, 'role' => 0)));
}

function test_email_campaign_got_picker_kind()
{
	$kinds = pg_picker_kinds();

	pg_assert_true(isset($kinds['email_campaign_got']), 'the registry has the kind');
	$kind = $kinds['email_campaign_got'];
	pg_assert_same(array('email_campaigns', 'id', 3, false, false), array($kind['source'], $kind['value'], $kind['role'], $kind['tree'], $kind['upload']));
	pg_assert_true(in_array('email_campaign_got', pg_picker_config_record_kinds(), true));

	pg_assert_true(pg_picker_role_rights('email_campaign_got', array('id' => 7, 'role' => 3, 'manage_emails' => true)), 'the right of the campaign screens');
	pg_assert_false(pg_picker_role_rights('email_campaign_got', array('id' => 7, 'role' => 3, 'manage_emails' => false)));

	$view = pg_picker_field_view($kind, 42, null);
	pg_assert_same('empty', $view['state'], 'a campaign that cannot be chosen leaves the field empty');
	$view = pg_picker_field_view($kind, 42, array('value' => 42, 'text' => 'Winter sale', 'detail' => 'Paused', 'state' => 'ok'));
	pg_assert_same(array('ok', 'Winter sale', 'Paused'), array($view['state'], $view['text'], $view['meta']));
}

function test_email_campaign_got_screens()
{
	$add = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_email_campaign.php');
	pg_assert_contains("pg_request_single_values(array('page_id', 'got_campaign_id', 'got_count'));", $add);
	pg_assert_contains('pg_email_campaign_got_field(', $add, 'the choice is in the Recipients card');
	pg_assert_contains('$groups, $entered_email_address, $got_campaign_id)', $add, 'and its people are picked with the groups');

	$edit = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_email_campaign.php');
	pg_assert_contains("'add_email_campaign.php?got_campaign_id=' . \$id", $edit);
	pg_assert_contains("lang('Send a correction')", $edit);
}

function test_email_campaign_got_source_is_kept_on_the_campaign()
{
	pg_assert_same(5, pg_email_campaign_got_source('campaign_received', '5'));
	pg_assert_same(0, pg_email_campaign_got_source('contact_group_joined', '5'), 'another action names another record');
	pg_assert_same(0, pg_email_campaign_got_source('', 5));
	pg_assert_same(0, pg_email_campaign_got_source('campaign_received', '-1'));

	require_once(PG_FUNCTIONS_DIR . '/includes/forms/email_campaign_profile_form.php');
	pg_assert_false(array_key_exists('campaign_received', pg_email_campaign_profile_actions()), 'no profile starts on it');
	pg_assert_false(in_array('campaign_received', pg_email_campaign_profile_actions(), true), 'no profile starts on it');
}

function test_email_campaign_got_chain_of_corrections()
{
	$sources = array(9 => 7, 7 => 5, 5 => 0, 3 => 4, 4 => 3);
	$asked = array();
	$read = function ($id) use ($sources, &$asked) {
		$asked[] = $id;
		return $sources[$id] ?? 0;
	};

	pg_assert_same(array(9, 7, 5), pg_email_campaign_got_chain(9, 7, $read), 'a correction of a correction reads the lists of the first');
	pg_assert_same(array(7, 5), $asked, 'the campaign itself is known');
	pg_assert_same(array(3, 4), pg_email_campaign_got_chain(3, 4, $read), 'a ring ends');
	pg_assert_same(array(8), pg_email_campaign_got_chain(8, 0, $read), 'any other campaign its own lists alone');
	pg_assert_same(array(8, 99), pg_email_campaign_got_chain(8, 99, $read), 'a deleted source ends it');
	pg_assert_same(21, count(pg_email_campaign_got_chain(1000, 1001, function ($id) {
		return $id + 1;
	})), 'twenty steps at most');
}

function test_email_campaign_got_send_reads_the_lists_of_the_source()
{
	$one = pg_email_campaign_list_counts_query(9, 'a@example.com');
	pg_assert_same(2, substr_count($one, "(contact_groups_email_campaigns_xref.email_campaign_id = '9')"));
	$many = pg_email_campaign_list_counts_query(array(9, '7', "5'"), 'a@example.com');
	pg_assert_same(2, substr_count($many, "(contact_groups_email_campaigns_xref.email_campaign_id IN ('9', '7', '5'))"));

	$send = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_send.php');
	pg_assert_contains('pg_email_campaign_list_counts_query(pg_email_campaign_got_list_ids($campaign_id, $action, $action_item_id), $email_address)', $send);
}

function test_email_campaign_insert_writes_recipients_in_batches()
{
	$rows = array();

	for ($i = 1; $i <= 1201; $i++) {
		$rows[] = 'p' . $i . '@example.com';
	}

	$batches = pg_email_campaign_recipient_batches($rows, array('p1@example.com' => 9));
	pg_assert_same(array(500, 500, 201), array_map('count', $batches));
	pg_assert_same(array('p1@example.com', 9), $batches[0][0]);
	pg_assert_same(array('p2@example.com', 0), $batches[0][1], 'no contact is 0');
	pg_assert_same(array(), pg_email_campaign_recipient_batches(array(), array()));
	pg_assert_same('INSERT INTO email_recipients (email_campaign_id, email_address, contact_id) VALUES (?, ?, ?), (?, ?, ?)', pg_email_campaign_recipient_insert_query(2));
}
