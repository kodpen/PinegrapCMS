<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the opt-in status on Import Users (import_users.php): the
 * contact made with a user follows the rule of Import Contacts
 * (includes/fn/contact_import.php). A file without an Opt In column asks
 * with a switch that starts off; with one, its column decides.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_import.php');

function import_users_opt_in_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

// The contact of one row: its cells read as the import reads them, then the
// opt-in rule. $columns is heading => contacts column, $row its cells.
function import_users_opt_in_row(array $columns, array $row, $agreed)
{
	if (!function_exists('pg_contact_import_row_opt_in')) {
		pg_assert_true(false, 'pg_contact_import_row_opt_in() is missing');
		return array('values' => array(), 'refused' => null, 'silent' => null);
	}

	$read = pg_user_import_contact_row($row, array_values($columns), array_keys($columns), array());

	return pg_contact_import_row_opt_in($read['values'], $agreed);
}

// opt_in was left out of the INSERT, so the column's default of 1 opted in
// every contact of a file without the column.
function test_import_users_without_the_column_follows_the_switch()
{
	$columns = array('Username' => 'username', 'Email' => 'email_address', 'First Name' => 'first_name');
	$row = array('ada', 'ada@example.com', 'Ada');

	$off = import_users_opt_in_row($columns, $row, '');
	pg_assert_same(array('email_address' => 'ada@example.com', 'first_name' => 'Ada', 'opt_in' => '0'), $off['values'], 'switch off: written as not opted in');
	pg_assert_same(false, $off['refused'], 'contacts on file keep their status');

	$on = import_users_opt_in_row($columns, $row, '1');
	pg_assert_same('1', $on['values']['opt_in'] ?? null, 'switch on: opted in');
	pg_assert_same(false, $on['refused'], 'contacts on file keep their status');

	pg_assert_same('0', import_users_opt_in_row($columns, $row, array('1'))['values']['opt_in'] ?? null, 'only the switch\'s own value');
}

function test_import_users_with_the_column_follows_the_column()
{
	$columns = array('Email' => 'email_address', 'Opt In' => 'opt_in');

	$no = import_users_opt_in_row($columns, array('ada@example.com', 'no'), '1');
	pg_assert_same('0', $no['values']['opt_in'] ?? null, 'a no, whatever the switch posts');
	pg_assert_same(true, $no['refused'], 'counts for every contact of the address');

	$yes = import_users_opt_in_row($columns, array('ada@example.com', 'yes'), '');
	pg_assert_same('1', $yes['values']['opt_in'] ?? null, 'a yes');
	pg_assert_same(false, $yes['refused'], 'changes no other contact');

	$empty = import_users_opt_in_row($columns, array('ada@example.com', ''), '1');
	pg_assert_same('0', $empty['values']['opt_in'] ?? null, 'an empty cell opts nobody in');
	pg_assert_same(false, $empty['refused'], 'and takes no consent away');
	pg_assert_same(true, $empty['silent'], 'but is counted');

	$unknown = import_users_opt_in_row($columns, array('ada@example.com', 'vielleicht'), '1');
	pg_assert_same(array(false, true), array($unknown['refused'], $unknown['silent']), 'a word that is neither yes nor no says as little');
}

function test_import_users_writes_the_answer()
{
	$source = import_users_opt_in_source('import_users.php');

	$insert = strpos($source, 'INSERT INTO contacts (');
	$rule = strpos($source, 'pg_contact_import_row_opt_in(');
	$kept = strpos($source, 'pg_contact_refused_sql() . " AND (" . pg_email_address_sql(\'email_address\', $email_address)');
	$consent = strpos($source, 'pg_contact_import_consent($email_address, $contact_id, $user_id)');
	$skipped = strpos($source, 'is already used by an earlier row of the file');

	pg_assert_true(($rule !== false) && ($rule < $insert), 'the rule is read before the contact is written');
	pg_assert_true(($kept !== false) && ($kept > $insert), 'a yes does not undo a refusal');
	pg_assert_true(($consent !== false) && ($consent > $kept), 'the switch writes a consent record, after that check');
	pg_assert_true(strpos($source, '$refuse_address($email_address, 0)') > $skipped, 'a no counts also on a row that is skipped');
	pg_assert_contains("pg_audit_record_many('create', 'contacts'", $source, 'the audit trail names who made the contacts');
}

// One rule, one switch, one script and one result on both screens.
function test_import_screens_share_the_opt_in_question()
{
	foreach (array('import_contacts.php', 'import_users.php') as $file) {
		$source = import_users_opt_in_source($file);

		foreach (array('pg_contact_import_opt_in_switch()', 'pg_contact_import_opt_in_script(', 'pg_contact_import_answer_headings(', 'pg_contact_import_refuse_address(', 'pg_contact_import_opt_in_result(') as $call) {
			pg_assert_contains($call, $source, $file . ' calls ' . $call);
		}

		pg_assert_false(strpos($source, "lang('These contacts agreed to receive commercial messages')") !== false, $file . ' has no words of its own');
	}
}

function test_import_users_consent_names_the_user()
{
	$event = pg_contact_import_consent_event('ada@example.com', 7, 12);

	pg_assert_same('import', $event['source'], 'given by the import');
	pg_assert_same(12, $event['user_id'] ?? null, 'the row is found by the imported user as well');
	pg_assert_true(is_array(pg_consent_log_row($event)), 'a row the log takes');
}
