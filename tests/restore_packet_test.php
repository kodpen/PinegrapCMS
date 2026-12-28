<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a restore that meets a row longer than the database server's
 * max_allowed_packet (includes/fn/backup_restore.php): it is refused before
 * it is sent, since the server would close the connection.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_restore_packet_limit()
{
	pg_assert_same('', pg_restore_packet_error(1022, 1024, 'ws_notes'), 'the longest that fits');
	pg_assert_same(true, pg_restore_packet_error(1023, 1024, 'ws_notes') !== '', 'the command byte fills the packet');
	pg_assert_same('', pg_restore_packet_error(50000000, 0, 'ws_notes'), 'a limit that could not be read refuses nothing');

	$error = pg_restore_packet_error(18 * 1048576, 16 * 1048576, 'ws_notes');

	pg_assert_contains('ws_notes', $error, 'the table');
	pg_assert_contains('18', $error, 'the size of the row');
	pg_assert_contains('16', $error, 'the limit of the server');
	pg_assert_contains('max_allowed_packet', $error, 'the setting to raise');
}

// No connection here: a statement that was sent would answer something else.
function test_restore_packet_statement_is_not_sent()
{
	$state = array('tables' => array('ws_notes'), 'table' => 'ws_notes', 'table_offset' => 0, 'sets' => array(), 'lock' => '');
	$before = $state;

	$result = pg_restore_run_statement($state, "INSERT INTO `ws_notes` VALUES (1,'" . str_repeat('a', 2000) . "');\n", 0, 1024);

	pg_assert_same('', $result['statement'], 'the message is the restore\'s own, not the server\'s');
	pg_assert_contains('max_allowed_packet', $result['error'], 'the reason');
	pg_assert_same($before, $state, 'nothing is recorded as loaded');
}
