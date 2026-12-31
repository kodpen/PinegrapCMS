<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for which conversation a WhatsApp or SMS message joins when a phone
 * number goes from one contact to another (includes/workspace/mail_phone.php,
 * includes/fn/contact_phone_held.php). No database.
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

// The steps run by tests/helpers/workspace_mail_phone_holder_run.php, for each
// transport; null without pdo_sqlite.
function _workspace_mail_phone_holder_run(array $steps, $transport)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');

		return null;
	}

	foreach ($steps as $index => $step) {
		$steps[$index] = is_array($step) ? array_merge(array($transport), $step) : $step;
	}

	$pipes = array();
	$process = proc_open(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/workspace_mail_phone_holder_run.php'), array(array('pipe', 'r'), array('pipe', 'w'), array('redirect', 1)), $pipes);
	fwrite($pipes[0], json_encode($steps));
	fclose($pipes[0]);
	$said = stream_get_contents($pipes[1]);
	fclose($pipes[1]);
	proc_close($process);
	$got = json_decode($said, true);
	pg_assert_true(is_array($got), 'the run answers: ' . $said);

	return is_array($got) ? $got : null;
}

// Contact 1 has the number and an open conversation, held by user 9; what
// happens then; one more message of the number, and another.
function _workspace_mail_phone_holder_after($change, $transport)
{
	$got = _workspace_mail_phone_holder_run(array_merge(
		array("INSERT INTO contacts (id, first_name, email_address, mobile_phone) VALUES (1, 'Anna', 'anna@example.test', '0171 2345678')", array('491712345678', 1), 'UPDATE ws_mail_conversations SET assignee_id = 9'),
		(array) $change,
		array(array('491712345678', 7), array('491712345678', 7))
	), $transport);

	if ($got !== null) {
		pg_assert_same(array(0), $got['locks'], 'every turn is given back');
		pg_assert_same(array('id' => 1, 'contact_id' => 1, 'status' => 'open', 'assignee_id' => 9), array_map(function ($value) {
			return is_numeric($value) ? (int) $value : $value;
		}, $got['conversations'][0]), 'the earlier conversation stays as it was');
	}

	return $got;
}

function test_workspace_mail_phone_holder_still_has_the_number()
{
	foreach (array('sms', 'whatsapp') as $transport) {
		foreach (array(
			'nothing changed'         => array(),
			'typed another way'       => "UPDATE contacts SET mobile_phone = '+49 171 2345678'",
			'moved to the home phone' => "UPDATE contacts SET mobile_phone = '', home_phone = '0171/2345678'",
			'moved to business phone' => "UPDATE contacts SET mobile_phone = '', business_phone = '0049 171 2345678'",
			'another has it too'      => "INSERT INTO contacts (id, mobile_phone) VALUES (2, '+491712345678')",
			'merged into one with it' => array(
				"INSERT INTO contacts (id, first_name, mobile_phone) VALUES (2, 'Anna', '+491712345678')", 'DELETE FROM contacts WHERE id = 1',
				"INSERT INTO audit_log (created_at, request_id, entity_type, entity_id, action, before_json) VALUES (2003, 'r', 'contact', 1, 'delete', '{}')",
				"INSERT INTO audit_log (created_at, request_id, entity_type, entity_id, action, after_json) VALUES (2003, 'r', 'contact', 2, 'merge', '{\"merged_ids\":\"1\"}')",
			),
		) as $how => $change) {
			$got = _workspace_mail_phone_holder_after($change, $transport);

			if ($got !== null) {
				pg_assert_same(array(1, 1, 1), array_column($got['messages'], 1), $transport . ', ' . $how . ': the message joins');
				pg_assert_same(array(false), $got['left'], $transport . ', ' . $how . ': the drawer says nothing');
			}
		}
	}
}

function test_workspace_mail_phone_holder_no_longer_has_the_number()
{
	$gone = "UPDATE contacts SET mobile_phone = '+4915100000001'";

	foreach (array('sms', 'whatsapp') as $transport) {
		foreach (array(
			'nobody has it'               => array(0, $gone),
			'a fax number is no phone'    => array(0, "UPDATE contacts SET mobile_phone = '', business_fax = '0171 2345678'"),
			'the same digits elsewhere'   => array(0, "UPDATE contacts SET home_country = 'AT'"),
			'one other contact has it'    => array(2, array($gone, "INSERT INTO contacts (id, mobile_phone) VALUES (2, '0171 2345678')")),
			'two others have it'          => array(0, array($gone, "INSERT INTO contacts (id, mobile_phone) VALUES (2, '0171 2345678'), (3, '+491712345678')")),
			'the contact was deleted'     => array(0, 'DELETE FROM contacts'),
			'merged into one without it'  => array(0, array(
				"INSERT INTO contacts (id, mobile_phone) VALUES (2, '')", 'DELETE FROM contacts WHERE id = 1',
				"INSERT INTO audit_log (created_at, request_id, entity_type, entity_id, action, before_json) VALUES (2003, 'r', 'contact', 1, 'delete', '{}')",
				"INSERT INTO audit_log (created_at, request_id, entity_type, entity_id, action, after_json) VALUES (2003, 'r', 'contact', 2, 'merge', '{\"merged_ids\":\"1\"}')",
			)),
			'the contact number is another person\'s' => array(1, array(
				"INSERT INTO audit_log (created_at, entity_type, entity_id, action, label) VALUES (2002, 'contact', 1, 'delete', 'anna@example.test')",
				"UPDATE contacts SET first_name = 'Berk', email_address = 'berk@example.test'",
			)),
		) as $how => $case) {
			$got = _workspace_mail_phone_holder_after($case[1], $transport);

			if ($got !== null) {
				pg_assert_same(array(1, 2, 2), array_column($got['messages'], 1), $transport . ', ' . $how . ': one new conversation, which the next message joins');
				pg_assert_same($case[0], $got['messages'][1][2], $transport . ', ' . $how . ': its contact');
				pg_assert_same(array(true, false), $got['left'], $transport . ', ' . $how . ': only the earlier one says so in its drawer');
			}
		}
	}
}

function test_workspace_mail_phone_holder_none_is_joined()
{
	foreach (array('sms', 'whatsapp') as $transport) {
		$got = _workspace_mail_phone_holder_run(array(array('491712345678', 0), "INSERT INTO contacts (id, mobile_phone) VALUES (2, '0171 2345678')", array('491712345678', 2)), $transport);

		if ($got !== null) {
			pg_assert_same(array(array('stored', 1, 0), array('stored', 1, 0)), $got['messages'], $transport . ': a conversation without a contact is joined and stays so');
		}
	}
}

function test_workspace_mail_phone_holder_is_told_in_the_drawer()
{
	$form = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/mail_phone.php');
	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_mail.js');

	pg_assert_contains("'number_left' => ws_mail_phone_number_left(\$target['conversation'])", $form, 'the form carries the sentence');
	pg_assert_contains("'number_left' => \$form['number_left']", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php'), 'the action passes it on');
	pg_assert_contains("form.appendChild(el('p', 'small mb-3', data.number_left));", $script, 'the drawer writes it as text');
}
