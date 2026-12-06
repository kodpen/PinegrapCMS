<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for new records and products of the assistant box and the checklist
 * of its instruction (includes/workspace/assist_record_new.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_record_new.php');

function test_workspace_flow_assist_record_new_checklist_read()
{
	$text = "Write a short post for each event.\n[ ] The title names the event\n  [ ]   It has a date \n[x] Not a check\n- [ ] Not at the line's start\n[ ]\n";

	pg_assert_same(array('The title names the event', 'It has a date'), ws_assist_checklist($text));
	pg_assert_same(array(), ws_assist_checklist('No checks here.'));
	pg_assert_same(array(), ws_assist_checklist(null));
}
