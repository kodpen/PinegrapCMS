<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what goes with a deleted record: the places that still hold a
 * record's upload by id (includes/fn/record_files.php) and the bell rows of
 * records deleted by a condition (includes/fn/notification_records.php
 * callers).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_files.php');

// The source of one function of a file, read without loading the file.
function _record_delete_hunt_function_source($file, $name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, 'function ' . $name . '(');

	if ($start === false) {
		return '';
	}

	$next = strpos($source, "\nfunction ", $start + 1);

	return ($next === false) ? substr($source, $start) : substr($source, $start, $next - $start);
}

// A short link to a file holds it by id (short_links.file_id): a record's
// upload a short link points at is not the record's to delete.
function test_record_delete_hunt_short_link_holds_file()
{
	$uses = pg_record_file_id_uses();

	pg_assert_true(isset($uses['short_links']) && in_array('file_id', $uses['short_links'], true), 'short_links.file_id is a use');
}

// A mail draft keeps its files as a comma list of ids (ws_mail_items.draft_files).
function test_record_delete_hunt_mail_draft_holds_file()
{
	pg_assert_true(function_exists('pg_record_file_id_list_uses'), 'the comma list uses are listed');

	if (!function_exists('pg_record_file_id_list_uses')) {
		return;
	}

	$uses = pg_record_file_id_list_uses();
	pg_assert_true(isset($uses['ws_mail_items']) && in_array('draft_files', $uses['ws_mail_items'], true), 'ws_mail_items.draft_files is a use');
	pg_assert_same(array(3, 12, 40), pg_record_file_id_list_ids(' 12,3,,x, 40 ,12,0'));
	pg_assert_same(array(), pg_record_file_id_list_ids(null));
}

// The REGEXP a comma list is matched by names whole ids only, and is '' for none.
function test_record_delete_hunt_list_regexp()
{
	if (!function_exists('pg_record_file_id_list_regexp')) {
		pg_assert_true(false, 'pg_record_file_id_list_regexp() exists');
		return;
	}

	pg_assert_same('', pg_record_file_id_list_regexp(array()));
	pg_assert_same('', pg_record_file_id_list_regexp(array(0, -3, 'x')));

	$regexp = pg_record_file_id_list_regexp(array(12, '5', 12));
	pg_assert_true(preg_match('/^[0-9|(),^$ *]+$/', $regexp) === 1, 'digits and REGEXP signs only: ' . $regexp);

	foreach (array('12' => 1, '3,12' => 1, '12,4' => 1, '4,5,6' => 1, '4, 5' => 1, '112' => 0, '123' => 0, '1,2' => 0, '51' => 0, '' => 0) as $list => $hit) {
		pg_assert_same($hit, preg_match('/' . $regexp . '/', (string) $list), 'list "' . $list . '"');
	}
}

// The removal of the starter site deletes the submissions and comments of
// its pages by a condition: their bell rows go with them.
function test_record_delete_hunt_starter_removal_bell_rows()
{
	$source = _record_delete_hunt_function_source('includes/install_starter_removal.php', 'pg_idt_remove_starter');

	pg_assert_true($source !== '', 'pg_idt_remove_starter() read');

	$calls = '';

	foreach (explode("\n", $source) as $line) {
		if (strpos($line, 'pg_notification_delete_record_gone(') !== false) {
			$calls .= $line . "\n";
		}
	}

	foreach (array('form_id', 'comment_id') as $kind) {
		pg_assert_contains("'" . $kind . "'", $calls, 'the bell rows of its deleted ' . $kind . ' records go');
	}
}

// A failed batch ends the retention pass, but the bell rows of the bookings
// the earlier batches removed still go.
function test_record_delete_hunt_booking_retention_failed_batch()
{
	$source = _record_delete_hunt_function_source('includes/fn/booking_retention.php', 'pg_booking_retention_run');

	pg_assert_true($source !== '', 'pg_booking_retention_run() read');

	$failed = strpos($source, '=== false) {');
	$bell = strpos($source, "pg_notification_delete_record_gone('booking')");

	pg_assert_true(($failed !== false) && ($bell !== false), 'the failure branch and the bell call are there');
	pg_assert_true(strpos(substr($source, $failed, 80), 'return') === false, 'a failed batch does not return before the bell rows go');
}
