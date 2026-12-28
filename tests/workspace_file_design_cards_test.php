<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a card of a file or a design says and what its Apply writes
 * (includes/workspace/changes.php, ai_file_kinds.php, ai_design_kinds.php,
 * ai_design_part_kinds.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_file_kinds.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// A text file whose words could not be read is not written over: the card
// could only show it as empty.
function test_ws_file_card_unread_text_is_kept()
{
	$made = ws_ai_wf_file_bytes(null, 'New words', 'utf-8');

	pg_assert_same(false, $made['ok'], 'a file too large or unreadable');
	pg_assert_true($made['error'] !== '', 'and the reason is said');
	pg_assert_same('New words', ws_ai_wf_file_bytes('', 'New words', 'utf-8')['bytes'], 'an empty file is filled');
	pg_assert_same("New words\n", ws_ai_wf_file_bytes("Old\n", 'New words', 'utf-8')['bytes'], 'the last line keeps its end');
	pg_assert_same('', ws_ai_wf_file_bytes('Old', '', 'utf-8')['bytes'], 'a file is emptied when that is asked');

	foreach (array('ws_change_check', 'ws_change_write_file') as $door) {
		pg_assert_contains('ws_ai_wf_file_bytes(', pg_test_function_source($door), $door . '() asks');
	}
}
