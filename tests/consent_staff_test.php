<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the consent log rows of staff, applications and erasures
 * (includes/fn/consent_staff.php), for reading them back from the audit trail
 * once (includes/fn/consent_trail.php), and that every writer of a contact's
 * opt-in in the panel, the API and the Workspace keeps its answer there. The
 * writes themselves run in tests/import_refusal_test.php (SQLite).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/consent_trail.php');
require_once(PG_FUNCTIONS_DIR . '/includes/iys/client.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_erase_state.php');

function _consent_staff_row($id, $status, $source, $token = 'A', $contact_id = 5, $at = 0)
{
	return array('id' => $id, 'created_at' => $at ?: 1000 + $id, 'person_token' => $token, 'contact_id' => $contact_id, 'channel' => 'email', 'purpose' => 'marketing', 'status' => $status, 'source' => $source);
}

function test_consent_staff_writes_only_what_changes()
{
	pg_assert_same(true, pg_consent_staff_due(array(), 'A', 5, false), 'the first answer');
	pg_assert_same(true, pg_consent_staff_due(array(), 'A', 5, true));
	pg_assert_same(false, pg_consent_staff_due(array(_consent_staff_row(1, 'refused', 'unsubscribe')), 'A', 5, false), 'the person said so');
	pg_assert_same(true, pg_consent_staff_due(array(_consent_staff_row(1, 'refused', 'unsubscribe')), 'A', 5, true));
	pg_assert_same(true, pg_consent_staff_due(array(_consent_staff_row(1, 'refused', 'unsubscribe'), array('purpose' => 'group:6') + _consent_staff_row(2, 'pending', 'form')), 'A', 5, false), 'the same no, after a confirmation mail');
	pg_assert_same(true, pg_consent_staff_due(array(_consent_staff_row(1, 'refused', 'import')), 'A', 5, false), 'a file\'s no gives way, staff\'s does not');
	pg_assert_same(false, pg_consent_staff_due(array(_consent_staff_row(1, 'granted', 'import')), 'A', 5, true));
	pg_assert_same(true, pg_consent_staff_due(array(_consent_staff_row(1, 'refused', 'panel', 'B')), 'A', 5, false), 'the contact had another address');
	pg_assert_same(true, pg_consent_staff_due(array(_consent_staff_row(1, 'refused', 'panel', 'A', 6), _consent_staff_row(2, 'granted', 'panel', 'B')), 'A', 5, false), 'the contact\'s own last answer was a yes');
	pg_assert_same(false, pg_consent_staff_due(array(_consent_staff_row(1, 'refused', 'panel', 'A', 6)), 'A', 5, false), 'another contact of the address said it');
}

function test_consent_erasure_rows_carry_the_token_alone()
{
	$token = str_repeat('a', 64);
	$number = str_repeat('b', 64);
	$events = pg_consent_erasure_events(array($token, $token, ''), array($number), 700);

	pg_assert_same(array('email ' . $token, 'sms ' . $token, 'sms ' . $number), array_map(function ($event) { return $event['channel'] . ' ' . $event['person_token']; }, $events));

	foreach ($events as $event) {
		$row = pg_consent_log_row($event);
		pg_assert_true(is_array($row), 'a row without a contact or an account');
		pg_assert_same(array(700, 0, 0, 'refused', 'erasure', '', ''), array($row['created_at'], $row['user_id'], $row['contact_id'], $row['status'], $row['source'], $row['ip'], $row['user_agent']));
	}
}

function test_consent_trail_missing_keeps_the_order_of_time()
{
	$token = str_repeat('a', 64);
	$event = function ($status, $at, $source = 'panel') use ($token) {
		return array('channel' => 'email', 'purpose' => 'marketing', 'status' => $status, 'source' => $source, 'person_token' => $token, 'created_at' => $at);
	};
	$held = function ($id, $status, $source, $at) use ($token) { return _consent_staff_row($id, $status, $source, $token, 5, $at); };
	$missing = function ($events, $rows) {
		return array_map(function ($row) { return $row['status'] . ' ' . $row['created_at']; }, pg_consent_trail_missing($events, $rows));
	};

	pg_assert_same(array('refused 100', 'granted 200'), $missing(array($event('refused', 100), $event('refused', 150), $event('granted', 200)), array()), 'one row a change');
	pg_assert_same(array('refused 100'), $missing(array($event('refused', 100)), array($held(1, 'granted', 'signup', 300))), 'an older one is written with its own time');
	pg_assert_same(array(), $missing(array($event('refused', 100)), array($held(1, 'refused', 'unsubscribe', 50))), 'said before');
	pg_assert_same(array('refused 100'), $missing(array($event('refused', 100)), array($held(1, 'refused', 'import', 50))), 'a file\'s no is not staff\'s');
	pg_assert_same(array(), $missing(array($event('refused', 100)), array($held(1, 'refused', 'panel', 101))), 'the log has it from the same save');
	pg_assert_same(array('refused 100'), $missing(array($event('refused', 100, 'erasure')), array($held(1, 'refused', 'unsubscribe', 50))), 'an erasure has its day');

	$rows = array($event('refused', 100), $event('granted', 200), $event('refused', 300, 'erasure'));
	$written = array();

	foreach (pg_consent_trail_missing($rows, array()) as $n => $row) {
		$written[] = $held(10 + $n, $row['status'], $row['source'], $row['created_at']);
	}

	pg_assert_same(3, count($written));
	pg_assert_same(array(), $missing($rows, $written), 'a second run finds them');
}

// İYS weighs its change against what it was told: the person's own answers.
function test_consent_staff_answers_are_not_iys_answers()
{
	$rows = array(_consent_staff_row(1, 'granted', 'signup'), _consent_staff_row(2, 'granted', 'panel'), _consent_staff_row(3, 'refused', 'api'), _consent_staff_row(4, 'refused', 'erasure'), _consent_staff_row(5, 'refused', 'iys'));

	pg_assert_same(array(1, 5), array_column(pg_iys_own_answers($rows), 'id'));
	pg_assert_contains('$rows = pg_consent_log_rows(', pg_test_function_source('pg_iys_apply_change'));
	pg_assert_contains('pg_consent_log_current(pg_iys_own_answers($rows))', pg_test_function_source('pg_iys_apply_change'));
}

// Whoever writes contacts.opt_in for staff or an application keeps the answer.
function test_consent_staff_every_writer_is_kept()
{
	$source = function ($file, $function) {
		preg_match('/^function ' . $function . '\(.*?^}/ms', str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file)), $found);

		return $found[0] ?? '';
	};

	foreach (array(
		array('includes/forms/contact_form.php', 'pg_contact_form_sync_opt_in', 'pg_consent_log_staff('),
		array('includes/forms/contact_form.php', 'pg_contact_form_new_opt_in_pass_on', 'pg_contact_form_sync_opt_in('),
		array('includes/forms/contact_form.php', 'pg_contact_bulk_set_opt_in', 'pg_consent_log_staff_many('),
		array('includes/fn/contact_list_edit.php', 'pg_contact_quick_update', 'pg_contact_form_sync_opt_in('),
		array('includes/fn/email_address_moved.php', 'pg_email_keep_opt_out', 'pg_consent_log_staff('),
		array('includes/fn/contact_import.php', 'pg_contact_import_refuse_address', "pg_consent_log_staff(\$on_file, \$address, false, array('source' => 'panel', 'announce' => false))"),
		array('includes/fn/contact_import.php', 'pg_contact_import_update', "'announce' => false"),
		array('includes/api/resources/customers.php', 'api_customers_create', 'api_customer_log_opt_in('),
		array('includes/api/resources/customers.php', 'api_customers_update', 'api_customer_log_opt_in('),
		array('includes/workspace/changes.php', 'ws_change_write_contact', 'pg_consent_log_staff('),
		array('includes/workspace/contact_opt_in_undo.php', 'ws_contact_opt_in_others_back', 'ws_contact_opt_in_logged_back('),
	) as $writer) {
		pg_assert_contains($writer[2], $source($writer[0], $writer[1]), $writer[1]);
	}

	foreach (array('add_contact.php' => 'pg_contact_form_new_opt_in_pass_on(', 'edit_contact.php' => 'pg_contact_form_sync_opt_in(') as $file => $writer) {
		pg_assert_contains($writer, (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}

	// A new contact's consent event follows its own.
	$create = $source('includes/api/resources/customers.php', 'api_customers_create');
	pg_assert_true(strpos($create, "pg_announce('customer.created'") < strpos($create, 'api_customer_log_opt_in('));
}

// Written once the engine is through the log, and only by an erasure a person
// asked for: the retention rules run the engine without it.
function test_consent_erasure_is_written_after_the_engine()
{
	$erase = pg_test_function_source('pg_privacy_erase');

	pg_assert_contains('$work->steps = pg_privacy_erase_steps($scope, $marks);', $erase);
	pg_assert_contains('pg_consent_log_erasure($scope, $marks);', pg_test_function_source('pg_privacy_erase_steps'));
	pg_assert_false(isset(pg_privacy_erase_tables()['consent_log']['last']), 'the log is through before the steps, which run before the entries marked 3');
	pg_assert_false(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/privacy_retention.php'), 'pg_consent_log_erasure(') !== false);
	pg_assert_false(strpos(pg_test_function_source('pg_privacy_erase_run'), 'pg_consent_log_erasure(') !== false);
}
