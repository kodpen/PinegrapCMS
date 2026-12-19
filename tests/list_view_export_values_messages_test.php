<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the typed export values of Message sends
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
