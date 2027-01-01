<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the form submissions that carry only a person's address: which
 * ones the address-only tick takes, and that the export and the erasure read
 * the same ones (includes/fn/privacy_own_forms.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_forms.php');

// The form's own field for the sender's address, by the rule of
// get_submitter_email_address(): the field filed with the contact's address,
// else the only e-mail field; an account is a sender of its own.
function test_privacy_address_forms_sender()
{
	$contact = array('contact_field' => 'email_address', 'type' => 'email address', 'data' => ' Ayse@Example.com ');
	$plain = array('contact_field' => '', 'type' => 'email address', 'data' => 'referee@example.com');

	pg_assert_same('ayse@example.com', pg_privacy_form_sender(array($plain, $contact), false), 'the contact\'s field, whatever stands before it');
	pg_assert_same('referee@example.com', pg_privacy_form_sender(array($plain), false), 'the only e-mail field');
	pg_assert_same('', pg_privacy_form_sender(array($plain, array('data' => '') + $plain), false), 'two e-mail fields name nobody, one left empty too');
	pg_assert_same('', pg_privacy_form_sender(array($plain, array('data' => '') + $contact), false), 'the contact\'s field left empty is a field');
	pg_assert_same('', pg_privacy_form_sender(array($plain), true), 'a plain field of a record an account made');
	pg_assert_same('ayse@example.com', pg_privacy_form_sender(array($contact), true), 'the contact\'s field of one');
	pg_assert_same('', pg_privacy_form_sender(array(), false));
}

function test_privacy_address_forms_follow_the_tick()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/privacy_address_forms_run.php') . ' 2>&1', $lines);
	$got = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($got), 'the run answers: ' . implode(' ', $lines));

	if (!is_array($got)) {
		return;
	}

	// 11 and 12 a visitor's, in either kind of form; 17 entered by staff for
	// the person; 19 whose contact and account are gone; 21 no row of another
	// record; 23 carries a name; 24 under the person's own staff account.
	pg_assert_same(array(11, 12, 17, 19, 21, 23), $got['one_name']['taken'], 'with one name at the address there is no tick: theirs, but for what staff look at themselves');
	pg_assert_same(array('taken' => array(), 'left' => 7), $got['not_ticked'], 'not ticked: left out and counted, the one that carries another name too');
	pg_assert_same(array('taken' => array(11, 12, 17, 19, 21, 24), 'left' => 1), $got['ticked'], 'ticked: theirs, the other name still counted');
	pg_assert_same(array(23), $got['his_name']['taken'], 'a name carried decides, as for any record');
	pg_assert_same(array('taken' => array(25), 'left' => 0), $got['only_theirs'], 'an address only they have needs no tick');
	pg_assert_same(array('taken' => array(), 'left' => 0), $got['nothing']);

	// Sent or saved under the account of Nour, without a contact: 31 her own,
	// 32 for Zoe, 33 without a name, 34 for somebody with a contact.
	pg_assert_same(array(32), $got['another'], 'the one that names another person is not the account\'s own');
	pg_assert_same(array('taken' => array(), 'left' => 1), $got['another_not_ticked'], 'left out and counted when the parent alone is meant');
	pg_assert_same(array('taken' => array(32), 'left' => 0), $got['another_ticked'], 'theirs when they are meant');
}

// One list for both, so neither names a submission the other does not.
function test_privacy_address_forms_one_list_for_export_and_erasure()
{
	$scope = pg_test_function_source('pg_privacy_erase_scope');
	$collect = pg_test_function_source('pg_privacy_export_collect');

	pg_assert_contains("pg_privacy_address_only_forms(\$scope['emails'], \$scope['user_ids'], \$meant)", $scope, 'the erasure');
	pg_assert_contains("\$form_ids = \$erase_scope['form_ids'];", $collect, 'the export takes the erasure\'s list');
	pg_assert_same(false, strpos($collect, "SELECT DISTINCT form_id FROM form_data"), 'and looks for none of its own');
	pg_assert_contains("pg_privacy_export_named_in(\$erase_scope['cell_ids'])", $collect, 'the fields the erasure empties in other records');
	pg_assert_contains("'forms' ", pg_test_function_source('pg_privacy_address_owners'));
}

// A record that is not the person's gives the field that names them, nothing
// of whose it is.
function test_privacy_address_forms_named_in_another_record()
{
	$cell = array('form_id' => '4', 'page_id' => '9', 'form_name' => 'Application', 'submitted_timestamp' => '100', 'form_field_id' => '2', 'name' => 'referee', 'data' => 'ayse@example.com', 'type' => 'standard');
	$rows = pg_privacy_export_named_rows(array($cell, array('form_field_id' => '3', 'name' => 'second') + $cell, array('form_id' => '5') + $cell));

	pg_assert_same(array(4, 5), array_column($rows, 'id'));
	pg_assert_same(array('referee', 'second'), array_column($rows[0]['fields'], 'name'), 'one row a record');
	pg_assert_same(array('id', 'page_id', 'form_name', 'submitted_timestamp', 'note', 'fields'), array_keys($rows[0]), 'no contact, account, address or code');
	pg_assert_same(array(), pg_privacy_export_named_rows(array()));
}
