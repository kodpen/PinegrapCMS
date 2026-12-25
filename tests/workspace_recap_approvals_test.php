<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The approvals in the summary of one channel (ws_recap_channel(),
 * includes/workspace/briefing.php): a request asked for before the
 * conversation was cleared can no longer be answered and is not counted.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');

function test_workspace_recap_approvals_leave_out_a_cleared_conversation()
{
	$result = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir);' . "\n" . <<<'PHP'
define('OUTPUT_PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');
$asked = array();
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_schema_has($table) { return true; }
function ws_live_messages_join_sql($channel, $message) { return 'LIVE ' . $channel . ' ' . $message; }
function ws_channel_floor($id) { return 60; }
function ws_marks_kind_ready() { return true; }
function ws_task_live_sql($alias = '') { return '1 = 1'; }
function ws_file_group_counted_sql() { return ''; }
function ws_unread_hidden_sql($me) { return ''; }
function db_items($sql) { return array(); }
function db_value($sql) { $GLOBALS['asked'][] = preg_replace('/\s+/', ' ', $sql); return 0; }
require PG_FUNCTIONS_DIR . '/includes/workspace/approvals.php';
require PG_FUNCTIONS_DIR . '/includes/workspace/briefing.php';
ws_recap_channel(array('id' => 7), array('id' => 3), 0);
echo json_encode(array('sql' => array_values(array_filter($asked, function ($sql) { return strpos($sql, 'ws_approval_people') !== false; }))));
PHP
	);

	if ($result === null) {
		return;
	}

	pg_assert_false(isset($result['error']), (string) ($result['error'] ?? ''));
	pg_assert_same(1, count($result['sql']), 'one count of approvals');
	pg_assert_contains('LIVE a.channel_id a.message_id', $result['sql'][0], 'asked after the clear');
	pg_assert_contains("a.channel_id = '3'", $result['sql'][0], 'in this channel');
}
