<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Faults found in the Communication area's tabs and gates
 * (includes/fn/messages_area.php): a tab or menu row must never lead to a
 * screen that refuses the person.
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
require_once PG_FUNCTIONS_DIR . '/includes/fn/messages_area.php';

/**
 * The body of a function in a source file, from its declaration to the next
 * top-level function.
 */
function messages_area_hunt_function_body($file, $name)
{
	$source = (string) file_get_contents($file);
	$start = strpos($source, 'function ' . $name . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\nfunction ", $start + 1);

	return ($end === false) ? substr($source, $start) : substr($source, $start, $end - $start);
}

function test_messages_area_mail_tab_asks_what_the_mail_screen_asks()
{
	// messages_mail.php refuses with "The workspace is not installed yet"
	// while the unread marks' table is missing; the tab, the menu row and
	// the pinned row are drawn from pg_messages_mail_visible(), so it must
	// ask the same, or they lead to that refusal.
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/messages_mail.php');
	pg_assert_contains('ws_mail_reads_ready()', $screen, 'the mail screen refuses without the unread marks');

	$gate = messages_area_hunt_function_body(PG_FUNCTIONS_DIR . '/includes/fn/messages_area.php', 'pg_messages_mail_visible');
	pg_assert_true($gate !== '', 'pg_messages_mail_visible() is found');
	pg_assert_contains('ws_mail_reads_ready()', $gate, 'the mail tab is left out while the mail screen would refuse');
}
