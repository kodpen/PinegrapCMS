<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the typed export values of the mail and SMS queues, Message sends
 * and Campaigns, from made-up records.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/list_view_export_rows.php');

function test_list_view_export_values_mail_queue()
{
	$at = list_view_export_rows_time();
	$cells = pg_mail_queue_list_row(list_view_export_rows_mail_record(), $at + 120)['cells'];

	pg_assert_same(array('type' => 'number', 'value' => 2), $cells['attempts']['export'] ?? null, 'the attempts');
	pg_assert_same(array('type' => 'datetime', 'value' => date('Y-m-d H:i:s', $at)), $cells['created']['export'] ?? null, 'the moment it was queued');
	pg_assert_same(array('type' => 'datetime', 'value' => date('Y-m-d H:i:s', $at + 60)), $cells['when']['export'] ?? null, 'the moment it was sent');
	pg_assert_same(array('type' => 'number', 'value' => 7), $cells['number']['export'] ?? null, 'the number');

	$cells = pg_mail_queue_list_row(list_view_export_rows_mail_record(array('status' => 'queued', 'send_after' => $at + 3600)), $at)['cells'];
	pg_assert_same(array('type' => 'datetime', 'value' => date('Y-m-d H:i:s', $at + 3600)), $cells['when']['export'] ?? null, 'the next attempt');

	$cells = pg_mail_queue_list_row(list_view_export_rows_mail_record(array('status' => 'queued', 'send_after' => '0')), $at)['cells'];
	pg_assert_false(isset($cells['when']['export']), '"On the next run" stays its words');

	$cells = pg_mail_queue_list_row(list_view_export_rows_mail_record(array('status' => 'failed')), $at)['cells'];
	pg_assert_same(array('type' => 'text', 'value' => ''), $cells['when']['export'] ?? null, 'a failed message has no moment: an empty cell');
}

function test_list_view_export_values_sms_queue()
{
	$at = list_view_export_rows_time();
	$cells = pg_sms_queue_list_row(list_view_export_rows_sms_record(), $at + 120)['cells'];

	pg_assert_same(array('type' => 'number', 'value' => 1), $cells['attempts']['export'] ?? null, 'the attempts');
	pg_assert_same(array('type' => 'datetime', 'value' => date('Y-m-d H:i:s', $at + 60)), $cells['when']['export'] ?? null, 'the moment it was sent');

	$cells = pg_sms_queue_list_row(list_view_export_rows_sms_record(array('status' => 'queued', 'expires_at' => $at)), $at + 1)['cells'];
	pg_assert_false(isset($cells['when']['export']), '"Expired" stays its word');
}

function test_list_view_export_values_messages_sends()
{
	$at = list_view_export_rows_time();
	$cells = list_view_export_rows_messages_sends()['cells'];

	pg_assert_same(array('type' => 'datetime', 'value' => date('Y-m-d H:i:s', $at)), $cells['at']['export'] ?? null, 'the send\'s moment');
}

function test_list_view_export_values_campaigns()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/messages_campaigns.php');

	pg_assert_contains("'datetime', \$start ? (int) \$start : false)", $source, 'an e-mail campaign\'s send time; none keeps its words');
	pg_assert_contains("'datetime', (\$start_at > 0) ? (int) \$start_at : false)", $source, 'an SMS campaign\'s send time');
	pg_assert_contains("'last_modified' => pg_list_table_when_cell(", $source, 'Last Modified through the when cell');
}
