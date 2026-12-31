<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rule that a record tied to another contact or account that
 * still exists is never taken by an address or a number alone
 * (includes/fn/privacy_tied_records.php), over the tables of
 * tests/helpers/privacy_tied_records_run.php.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');

/** What the run answers, null without pdo_sqlite. */
function _privacy_tied_records_run()
{
	static $got = false;

	if ($got !== false) {
		return $got;
	}

	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return $got = null;
	}

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/privacy_tied_records_run.php') . ' 2>&1', $lines);
	$got = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($got), 'the run answers: ' . implode(' ', $lines));

	return $got = (is_array($got) ? $got : null);
}

function test_privacy_tied_records_stay_with_their_contact()
{
	if (($got = _privacy_tied_records_run()) === null) {
		return;
	}

	foreach (array('bora', 'by_address') as $case) {
		pg_assert_same(false, $got[$case]['asked'], 'one person has the address and the number');
		pg_assert_same(array(12, 13, 14, 15), $got[$case]['orders'], 'theirs, nobody\'s, a gone contact\'s and an earlier holder\'s of the number');
		pg_assert_same($got[$case]['orders'], $got[$case]['copied'], 'the copy takes the same');
		pg_assert_same(array(62, 63, 64), $got[$case]['email_recipients'], 'one without a day stays with whoever has the number');
		pg_assert_same(array(43), $got[$case]['waiting_tickets'], 'by the address and by the number');
		pg_assert_same(array(53), $got[$case]['feedback_responses'], 'by the hash of either');
	}
}

function test_privacy_tied_records_a_message_goes_by_what_it_is_about()
{
	if (($got = _privacy_tied_records_run()) === null) {
		return;
	}

	pg_assert_same(array(22, 23, 24), $got['bora']['whatsapp_outbox']);
	pg_assert_same(array(32, 33, 35, 36, 38), $got['bora']['sms_outbox'], 'a campaign\'s and an order\'s; one sent to another number than the order\'s is not its customer\'s');
	pg_assert_same(array(72, 73), $got['bora']['mail_outbox'], 'an e-mail about an order or a form the same');
	pg_assert_same(array(31, 34), $got['ayla']['sms_outbox'], 'the other person has theirs without a tick');
	pg_assert_same(array(21, 25), $got['ayla']['whatsapp_outbox']);
}

function test_privacy_tied_records_stay_with_their_account()
{
	if (($got = _privacy_tied_records_run()) === null) {
		return;
	}

	pg_assert_same(array(82, 83), $got['bora']['watchers'], 'an account that is gone holds nothing');
	pg_assert_same(array(92, 93), $got['bora']['bookings'], 'a booking in the person\'s name is theirs, whoever made it');
	pg_assert_same(array(95, 96), $got['bora']['chat_conversations'], 'a conversation goes by its address');
}

function test_privacy_tied_records_keep_their_own_fields()
{
	if (($got = _privacy_tied_records_run()) === null) {
		return;
	}

	pg_assert_same(array(302, 303, 305), $got['bora']['cells'], 'a field naming a further person is about them; the sender\'s own is not');
	pg_assert_same(array(102, 103), $got['bora']['revised'], 'so are the revisions');
	pg_assert_same(array(3, 4), $got['lines'], 'the lines of contacts that have the number now');
	pg_assert_same(array(401), $got['accounts'], 'an account with the address that another contact is linked to');
}

function test_privacy_tied_records_the_row()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_tied_records.php');

	$whose = pg_privacy_whose(array('person' => array('contact_ids' => array(2), 'user_ids' => array(10), 'emails' => array('a@example.com')), 'contacts' => array(array('first_name' => 'Bora', 'last_name' => 'Ak'))));
	$live = array('contacts' => array(1, 2), 'users' => array(9, 10));
	$tied = function ($contact_id, $user_id, $name = '', $first = false) use ($whose, $live) {
		return pg_privacy_row_is_tied(array('contact_id' => $contact_id, 'user_id' => $user_id, 'name' => $name), $whose, $live, $first);
	};

	pg_assert_same(array(true, true, false, false), array($tied(1, 0), $tied(0, 9), $tied(2, 9), $tied(1, 10)), 'a tie of the person\'s own decides');
	pg_assert_same(array(false, false, false), array($tied(0, 0), $tied(99, 0), $tied(0, 0, 'Dora Er')), 'nobody, a contact that is gone, a name alone');
	pg_assert_same(array(true, false, true), array($tied(1, 0, 'Bora Ak'), $tied(1, 0, 'BORA ak', true), $tied(1, 0, 'Ayla', true)), 'the name first only where the table says so');

	$meant = array('contact_ids' => array(1));
	pg_assert_same($meant, pg_privacy_whose(array('meant' => $meant)), 'a shared address: the people ticked');
}

function test_privacy_tied_records_what_a_message_is_about()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_tied_records.php');

	foreach (array(
		'order:12:shipped:4'  => array('orders', 12),
		'form:7'              => array('forms', 7),
		'volunteer:3:8:start' => array('volunteers', 8),
		'smscampaign:3:8'     => array('contacts', 8),
		'feedback:5:r'        => array('feedback_responses', 5),
	) as $about => $record) {
		pg_assert_same(array('table' => $record[0], 'id' => $record[1]), pg_privacy_message_about($about), $about);
	}

	foreach (array('', null, 'order', 'order:0', 'order:x', 'flow:1:2:3', 'smscampaign:3') as $about) {
		pg_assert_same(null, pg_privacy_message_about($about), (string) $about);
	}
}

// Every lookup of the copy and of the erasure says whose the records are.
function test_privacy_tied_records_every_reader_asks()
{
	foreach (array('pg_privacy_export_collect', 'pg_privacy_erase_scope') as $reader) {
		$source = pg_test_function_source($reader);
		pg_assert_contains('$meant = pg_privacy_whose($found);', $source, $reader);
		preg_match_all('/pg_privacy_address_where\(/', $source, $calls);
		pg_assert_true(count($calls[0]) > 1, $reader);

		foreach (explode("\n", $source) as $line) {
			pg_assert_true((strpos($line, 'pg_privacy_address_where(') === false) || (strpos($line, 'meant') !== false), trim($line));
		}
	}

	pg_assert_contains('pg_privacy_whose($found)', pg_test_function_source('pg_privacy_person_numbers'));

	foreach (array('_pg_privacy_erase_document_mail_rows', 'pg_privacy_letter_ids') as $reader) {
		pg_assert_contains('pg_privacy_tied_accounts($scope)', pg_test_function_source($reader), $reader);
	}

	pg_assert_same(array('chat_conversations', 'erp_accounts', 'ws_mail_conversations'), (function () {
		$names = array_keys(array_filter(pg_privacy_address_owners(), function ($owners) { return !empty($owners['by_address']); }));
		sort($names);
		return $names;
	})(), 'the tables read by the address as they stand');
}
