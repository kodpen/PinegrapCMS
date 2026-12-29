<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the line My Campaign Profiles > Export writes for one profile
 * (pg_csv_export_line()): read back with the campaign profiles import's
 * reader (pg_csv_row_read()), a text cell ending in a backslash, a
 * quote after a backslash and a formula trigger come back as they were.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/csv_row_read.php');

/**
 * The rows of $bytes, as import_email_campaign_profiles.php
 * reads them.
 */
function campaign_profile_export_csv_test_rows($bytes)
{
	$handle = fopen('php://temp', 'w+');
	fwrite($handle, $bytes);
	rewind($handle);
	$rows = array();

	while (($row = pg_csv_row_read($handle, ',')) !== false) {
		$rows[] = $row;
	}

	fclose($handle);

	return $rows;
}

function test_campaign_profile_export_csv_trailing_backslash_keeps_the_next_row()
{
	$bytes =
		pg_csv_export_line(array('x', 'C:\\dir\\', '1'), array(0, 1)) .
		pg_csv_export_line(array('y', 'z', '2'), array(0, 1));

	pg_assert_same(
		array(array('x', 'C:\\dir\\', '1'), array('y', 'z', '2')),
		campaign_profile_export_csv_test_rows($bytes),
		'two rows, the backslash kept'
	);
}

function test_campaign_profile_export_csv_quotes_and_backslashes_round_trip()
{
	$texts = array('a"b', 'a\\"b', 'end\\\\', 'line' . "\n" . 'two', '');
	$rows = campaign_profile_export_csv_test_rows(pg_csv_export_line($texts, array(0, 1, 2, 3, 4)));

	pg_assert_same(array($texts), $rows, 'every cell as written');
}

function test_campaign_profile_export_csv_guards_only_the_text_cells()
{
	$rows = campaign_profile_export_csv_test_rows(pg_csv_export_line(array('=SUM(A1)', '-5'), array(0)));

	pg_assert_same("'=SUM(A1)", $rows[0][0], 'text cell guarded');
	pg_assert_same('=SUM(A1)', pg_csv_formula_unguard($rows[0][0]), 'the import takes the guard off');
	pg_assert_same('-5', $rows[0][1], 'a value cell is left as it is');
}

function test_campaign_profile_export_csv_export_uses_the_line_writer()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/view_email_campaign_profiles.php');

	pg_assert_true(strpos($source, 'pg_csv_export_line(') !== false, 'the export writes its rows with pg_csv_export_line()');
	pg_assert_true(strpos($source, "'\"' . csv_cell(") === false, 'no hand-quoted cell left');
}
