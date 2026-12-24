<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the ERP audit trail's exported file (erp_audit_lines()
 * and erp_audit_csv() in includes/erp/audit.php): it holds every line of the
 * filter, however many there are, read in slices.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/audit.php');

// The lines read and the slices asked for, for a trail numbered $total to 1.
function erp_audit_export_whole_run($total, $slice = 1000)
{
	$asked = array();
	$read = function ($last, $count) use ($total, &$asked) {
		$asked[] = $last;
		$from = ($last > 0) ? $last - 1 : $total;
		$rows = array();

		for ($id = $from; ($id > 0) && (count($rows) < $count); $id--) {
			$rows[] = array('id' => (string) $id);
		}

		return $rows;
	};
	$lines = array();

	foreach (erp_audit_lines($read, $slice) as $row) {
		$lines[] = (int) $row['id'];
	}

	return array('lines' => $lines, 'asked' => $asked);
}

function test_erp_audit_export_holds_every_line_past_fifty_thousand()
{
	$file = erp_audit_export_whole_run(51500);

	pg_assert_same(51500, count($file['lines']), 'lines in the file');
	pg_assert_same(51500, $file['lines'][0], 'the newest first');
	pg_assert_same(1, $file['lines'][count($file['lines']) - 1], 'down to the oldest');
	pg_assert_same(51500, count(array_unique($file['lines'])), 'none twice');
}

function test_erp_audit_export_reads_on_from_the_last_line()
{
	pg_assert_same(array('lines' => array(5, 4, 3, 2, 1), 'asked' => array(0, 4, 2)), erp_audit_export_whole_run(5, 2), 'each slice starts below the one before');
	pg_assert_same(array('lines' => array(4, 3, 2, 1), 'asked' => array(0, 3, 1)), erp_audit_export_whole_run(4, 2), 'a last slice that is full');
	pg_assert_same(array('lines' => array(), 'asked' => array(0)), erp_audit_export_whole_run(0, 2), 'an empty trail');
}

function test_erp_audit_export_writes_what_is_read_without_a_time_limit()
{
	$source = pg_test_function_source('erp_audit_csv');

	pg_assert_contains('foreach (erp_audit_lines($read) as $row)', $source, 'the file takes every line');
	pg_assert_contains('set_time_limit(0)', $source, 'and may take longer than a page');
}
